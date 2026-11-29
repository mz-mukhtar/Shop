<?php

namespace Tests\Feature;

use App\Exceptions\MissingTenantContext;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleBatchAllocation;
use App\Models\SaleLine;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\Support\TenantResolver;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware(['web', 'tenant'])->group(function (): void {
            Route::get('/_test/products/{product}', function (Product $product) {
                Gate::authorize('view', $product);

                return response()->json(['id' => $product->id, 'name' => $product->name]);
            });
            Route::post('/_test/products/{product}', function (Request $request, Product $product) {
                Gate::authorize('update', $product);
                $product->fill($request->validate(['name' => ['required', 'string'], 'category_id' => ['nullable', 'integer']]))->save();

                return response()->json(['id' => $product->id, 'name' => $product->name]);
            });
            Route::get('/_test/failure', fn () => abort(409));
        });
    }

    public function test_missing_context_reads_fail_closed_even_in_console_testing_environment(): void
    {
        $this->expectException(MissingTenantContext::class);
        Product::query()->get();
    }

    public function test_missing_context_cannot_create_a_record(): void
    {
        $this->expectException(MissingTenantContext::class);
        (new Product(['sku' => 'NO-CONTEXT', 'name' => 'Denied']))->save();
    }

    public function test_context_precedes_binding_filters_other_shops_and_cleans_up_after_responses(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $pa = $this->withinTenant($a, fn () => Product::factory()->create());
        $pb = $this->withinTenant($b, fn () => Product::factory()->create());
        $ua = User::factory()->owner()->create(['tenant_id' => $a->id]);
        $ub = User::factory()->owner()->create(['tenant_id' => $b->id]);

        $this->withSession(['auth_version' => $ua->session_version])->actingAs($ua)->getJson('/_test/products/'.$pa->id)->assertJson(['id' => $pa->id]);
        $this->assertNull(app(TenantContext::class)->get());
        $this->getJson('/_test/products/'.$pb->id)->assertNotFound();
        $this->assertNull(app(TenantContext::class)->get());
        $this->withSession(['auth_version' => $ub->session_version])->actingAs($ub)->getJson('/_test/products/'.$pb->id)->assertJson(['id' => $pb->id]);
        $this->getJson('/_test/failure')->assertConflict();
        $this->assertNull(app(TenantContext::class)->get());
        $this->get('/')->assertOk();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_context_cannot_be_selected_by_client_headers_or_body(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $product = $this->withinTenant($a, fn () => Product::factory()->create());
        $user = User::factory()->owner()->create(['tenant_id' => $a->id]);

        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->getJson('/_test/products/'.$product->id, ['X-Tenant-ID' => (string) $b->id])->assertForbidden();
        $this->postJson('/_test/products/'.$product->id, ['name' => 'Denied', 'tenant_id' => $b->id])->assertForbidden();
        $this->postJson('/_test/products/'.$product->id, ['name' => 'Denied', 'tenant_id' => [$a->id]])->assertForbidden();
        $this->assertDatabaseMissing('products', ['id' => $product->id, 'name' => 'Denied']);
    }

    public function test_owner_write_path_checks_foreign_key_ownership_and_persists_valid_changes(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $product = $this->withinTenant($a, fn () => Product::factory()->create());
        $foreignCategory = $this->withinTenant($b, fn () => Category::factory()->create());
        $user = User::factory()->owner()->create(['tenant_id' => $a->id]);

        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->postJson('/_test/products/'.$product->id, ['name' => 'Denied', 'category_id' => $foreignCategory->id])->assertJsonValidationErrors('category_id');
        $this->assertDatabaseMissing('products', ['id' => $product->id, 'name' => 'Denied']);
        $this->postJson('/_test/products/'.$product->id, ['name' => 'Permitted'])->assertJson(['name' => 'Permitted']);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'tenant_id' => $a->id, 'name' => 'Permitted']);
    }

    public function test_cross_shop_related_ids_are_rejected_on_model_writes(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $foreign = $this->withinTenant($b, fn () => [
            Category::factory()->create(), Supplier::factory()->create(), Product::factory()->create(),
            InventoryBatch::factory()->create(), InventoryBatchItem::factory()->create(),
            Customer::factory()->create(), Sale::factory()->create(), SaleLine::factory()->create(),
        ]);
        $user = User::factory()->create(['tenant_id' => $b->id]);
        $cases = [
            [Product::class, 'category_id', $foreign[0]->id], [InventoryBatch::class, 'supplier_id', $foreign[1]->id],
            [InventoryBatchItem::class, 'product_id', $foreign[2]->id], [InventoryBatchItem::class, 'batch_id', $foreign[3]->id],
            [Sale::class, 'customer_id', $foreign[5]->id], [Sale::class, 'user_id', $user->id],
            [SaleLine::class, 'sale_id', $foreign[6]->id], [SaleLine::class, 'product_id', $foreign[2]->id],
            [SaleBatchAllocation::class, 'sale_line_id', $foreign[7]->id], [SaleBatchAllocation::class, 'inventory_batch_item_id', $foreign[4]->id],
        ];

        $this->withinTenant($a, function () use ($cases): void {
            foreach ($cases as [$class, $field, $id]) {
                $record = $class::factory()->make();
                $record->setAttribute($field, $id);
                try {
                    $record->save();
                    $this->fail('A cross-shop parent was accepted.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey($field, $exception->errors());
                }
            }
        });
    }

    public function test_same_shop_allocation_still_requires_matching_product(): void
    {
        $tenant = Tenant::factory()->create();
        $this->withinTenant($tenant, function (): void {
            $allocation = SaleBatchAllocation::factory()->make();
            $other = InventoryBatchItem::factory()->create();
            $allocation->inventory_batch_item_id = $other->id;
            $this->expectException(ValidationException::class);
            $allocation->save();
        });
    }

    public function test_ownership_cannot_be_reassigned_or_bypassed_with_a_preloaded_model(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $product = $this->withinTenant($a, fn () => Product::factory()->create());
        $this->withinTenant($b, function () use ($product): void {
            $product->name = 'Denied';
            try {
                $product->save();
                $this->fail('Preloaded cross-shop save succeeded.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('tenant_id', $exception->errors());
            }
            try {
                $product->delete();
                $this->fail('Preloaded cross-shop delete succeeded.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('tenant_id', $exception->errors());
            }
        });
        $this->withinTenant($a, function () use ($product, $b): void {
            $product->tenant_id = $b->id;
            $this->expectException(ValidationException::class);
            $product->save();
        });
    }

    #[DataProvider('roles')]
    public function test_write_policy_denies_unapproved_roles_including_platform_admin(string $role, int $status): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->withinTenant($tenant, fn () => Product::factory()->create());
        $user = User::factory()->create(['tenant_id' => $role === 'super_admin' ? null : $tenant->id, 'role' => $role]);

        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->postJson('/_test/products/'.$product->id, ['name' => 'Updated'])->assertStatus($status);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => $status === 200 ? 'Updated' : $product->name]);
    }

    public static function roles(): array
    {
        return ['owner' => ['owner', 200], 'manager' => ['manager', 200], 'cashier' => ['cashier', 403], 'storekeeper' => ['storekeeper', 403], 'accountant' => ['accountant', 403], 'platform' => ['super_admin', 403]];
    }

    public function test_unverified_unassigned_and_inactive_shop_access_is_denied(): void
    {
        $tenant = Tenant::factory()->create(['is_public_in_directory' => false]);
        $product = $this->withinTenant($tenant, fn () => Product::factory()->create());
        $user = User::factory()->owner()->create(['tenant_id' => $tenant->id]);
        $this->getJson('/_test/products/'.$product->id)->assertUnauthorized();
        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->getJson('/_test/products/'.$product->id)->assertOk();
        $this->assertNull(TenantResolver::fromSlug($tenant->slug));
        $user->forceFill(['email_verified_at' => null])->save();
        $this->getJson('/_test/products/'.$product->id)->assertForbidden();
        $user->forceFill(['email_verified_at' => now(), 'tenant_id' => null])->save();
        $this->getJson('/_test/products/'.$product->id)->assertUnauthorized();
        $user->forceFill(['tenant_id' => $tenant->id])->save();
        $this->withSession(['auth_version' => $user->session_version])->actingAs($user);
        foreach (['pending', 'suspended'] as $status) {
            $tenant->update(['status' => $status]);
            $this->getJson('/_test/products/'.$product->id)->assertForbidden();
        }
    }

    public function test_no_context_rejects_preloaded_save_increment_and_delete(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->withinTenant($tenant, fn () => Product::factory()->create());
        foreach ([fn () => $product->save(), fn () => $product->increment('low_stock_threshold'), fn () => $product->delete()] as $write) {
            try {
                $write();
                $this->fail('A preloaded write bypassed missing context.');
            } catch (MissingTenantContext $exception) {
                $this->assertStringContainsString('authorized tenant context', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('products', ['id' => $product->id, 'low_stock_threshold' => 5]);
    }

    public function test_policy_rechecks_role_and_rejects_untrusted_permission_profiles(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->withinTenant($tenant, fn () => Product::factory()->create());
        $owner = User::factory()->owner()->create(['tenant_id' => $tenant->id]);
        foreach ([['schema_version' => 1, 'denied' => ['catalog.manage']], ['allow' => '*'], ['schema_version' => 1, 'denied' => [['bad']]]] as $permissions) {
            $owner->forceFill(['permissions_json' => $permissions])->save();
            $this->withSession(['auth_version' => $owner->session_version])->actingAs($owner)->postJson('/_test/products/'.$product->id, ['name' => 'Denied'])->assertForbidden();
        }
        $owner->forceFill(['permissions_json' => null])->save();
        User::query()->whereKey($owner->id)->update(['role' => 'cashier']);
        $this->withSession(['auth_version' => $owner->session_version])->actingAs($owner)->postJson('/_test/products/'.$product->id, ['name' => 'Denied'])->assertForbidden();
        $this->assertDatabaseMissing('products', ['id' => $product->id, 'name' => 'Denied']);
    }

    public function test_trusted_context_cleanup_runs_when_console_callback_throws(): void
    {
        $tenant = Tenant::factory()->create();
        try {
            $this->withinTenant($tenant, function (): void {
                throw new \RuntimeException('Expected fixture failure');
            });
        } catch (\RuntimeException) {
            $this->assertNull(app(TenantContext::class)->get());
        }
    }
}
