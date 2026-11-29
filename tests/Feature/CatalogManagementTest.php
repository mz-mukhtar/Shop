<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CatalogService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function signIn(User $actor): static
    {
        return $this->withSession(['auth_version' => $actor->session_version])->actingAs($actor);
    }

    /** @return array<string,mixed> */
    private function data(array $overrides = []): array
    {
        return $overrides + ['name' => 'Coffee', 'sku' => 'COFFEE', 'barcode' => '12345', 'unit' => 'pcs', 'selling_price' => '123.45', 'category_id' => null, 'specifications' => [['key' => 'Color', 'value' => 'Brown']]];
    }

    public function test_categories_and_suppliers_create_edit_search_archive_and_preserve_references(): void
    {
        $owner = User::factory()->owner()->create();
        $this->signIn($owner)->post('/shop/categories', ['name' => 'Food', 'description' => 'Food category'])->assertRedirect('/shop/categories');
        $category = DB::table('categories')->where('tenant_id', $owner->tenant_id)->sole();
        $this->patch('/shop/categories/'.$category->id, ['name' => 'Fresh Food', 'lock_version' => 1])->assertRedirect();
        $this->get('/shop/categories?search=Fresh')->assertInertia(fn (Assert $page) => $page->component('Shop/CatalogResources')->has('records.data', 1)->where('records.data.0.name', 'Fresh Food'));
        $this->postJson('/shop/categories', ['name' => 'fresh food'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->post('/shop/suppliers', ['name' => 'Wholesale', 'email' => 'supplier@example.test', 'notes' => 'Contact first'])->assertRedirect();
        $supplier = DB::table('suppliers')->where('tenant_id', $owner->tenant_id)->sole();
        $this->patch('/shop/suppliers/'.$supplier->id, ['name' => 'Wholesale updated', 'phone' => '0911111111', 'lock_version' => 1])->assertRedirect();
        $this->get('/shop/suppliers?search=updated')->assertInertia(fn (Assert $page) => $page->where('records.data.0.phone', '0911111111'));
        $this->post('/shop/categories/'.$category->id.'/lifecycle', ['archived' => true, 'lock_version' => 2])->assertRedirect();
        $this->post('/shop/suppliers/'.$supplier->id.'/lifecycle', ['archived' => true, 'lock_version' => 2])->assertRedirect();
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertNotNull(DB::table('categories')->value('archived_at'));
        $this->get('/shop/categories')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->get('/shop/categories?archived=1')->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
    }

    public function test_products_use_decimal_strings_normalized_identifiers_and_explicit_safe_dtos(): void
    {
        $owner = User::factory()->owner()->create();
        $this->signIn($owner)->post('/shop/products', $this->data(['sku' => ' coffee ', 'barcode' => ' bc-01 ']))->assertRedirect();
        $record = DB::table('products')->where('tenant_id', $owner->tenant_id)->sole();
        $this->assertSame('COFFEE', $record->sku);
        $this->assertSame('BC-01', $record->barcode);
        $this->assertSame('123.45', number_format($record->selling_price, 2, '.', ''));
        $this->assertFalse((bool) $record->is_published_publicly);
        $this->assertDatabaseCount('inventory_batch_items', 0);
        $this->get('/shop/products/'.$record->id)->assertInertia(fn (Assert $page) => $page->component('Shop/Products/Show')->where('product.selling_price', '123.45')->where('product.specifications.0.key', 'Color')->missing('product.tenant_id')->missing('product.parameters_json')->missing('product.purchase_cost')->missing('product.image_path'));
        $this->patch('/shop/products/'.$record->id, $this->data(['sku' => 'UPDATED', 'lock_version' => 1, 'selling_price' => '99999999.99']))->assertRedirect();
        $this->assertSame('99999999.99', app(TenantContext::class)->runForUser($owner, fn () => Product::findOrFail($record->id)->selling_price));
        $this->get('/shop/products/create')->assertInertia(fn (Assert $page) => $page->component('Shop/Products/Form'));
    }

    public function test_home_shortcuts_follow_capacity_and_receiving_permissions(): void
    {
        $owner = User::factory()->owner()->create(['permissions_json' => ['schema_version' => 1, 'denied' => ['costs.view']]]);
        $this->signIn($owner)->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('actions.create', route('shop.products.create'))->where('actions.stock', route('shop.inventory.index'))
            ->where('actions.receive', null)->where('atProductLimit', false));
        $tenant = $owner->tenant;
        $snapshot = $tenant->plan_snapshot_json;
        $snapshot['max_products'] = 0;
        $tenant->forceFill(['plan_snapshot_json' => $snapshot])->save();
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('actions.create', null)->where('atProductLimit', true));
        $this->post('/shop/products', $this->data())->assertSessionHasErrors(['operation' => 'catalogui.capacity']);
    }

    public function test_private_preview_and_publication_follow_the_directory_and_product_version(): void
    {
        $owner = User::factory()->owner()->create();
        $this->signIn($owner)->post('/shop/products', $this->data(['selling_price' => '0']))->assertRedirect();
        $product = DB::table('products')->where('tenant_id', $owner->tenant_id)->sole();
        $path = '/shop/products/'.$product->id;
        DB::table('products')->where('id', $product->id)->update(['image_url' => '/legacy/coffee.png']);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('product.image_url', '/legacy/coffee.png'));
        $this->get($path.'/preview')->assertInertia(fn (Assert $page) => $page->where('product.image_url', '/legacy/coffee.png')->component('Shop/Products/Preview')
            ->has('product', 5)->where('product.price', '0.00')->where('listing.published', false));
        $this->patch($path.'/publication', ['published' => true, 'lock_version' => 1])->assertRedirect($path);
        $this->patchJson($path.'/publication', ['published' => false, 'lock_version' => 1])->assertConflict();
        $this->patch($path, $this->data(['lock_version' => 2]))->assertRedirect($path);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('shops.data.0.products.0.name', 'Coffee'));
        $tenant = $owner->tenant;
        $tenant->update(['is_public_in_directory' => false]);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('listing.published', true)
            ->where('listing.blocker', 'hidden_shop')->where('listing.settings', route('shop.settings')));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('shops.data', 0));
        $snapshot = $tenant->plan_snapshot_json;
        $snapshot['features']['live_showcase'] = false;
        $tenant->forceFill(['is_public_in_directory' => true, 'plan_snapshot_json' => $snapshot])->save();
        $this->get($path.'/preview')->assertInertia(fn (Assert $page) => $page->where('listing.blocker', 'directory_plan')
            ->where('listing.action', null)->where('listing.settings', null));
        $this->patchJson($path.'/publication', ['published' => false, 'lock_version' => 3])->assertForbidden();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('shops.data', 0));
    }

    public function test_staff_and_guests_cannot_preview_or_publish_directly(): void
    {
        $owner = User::factory()->owner()->create();
        $product = app(TenantContext::class)->runForUser($owner, fn () => Product::factory()->create());
        $path = '/shop/products/'.$product->id;
        $this->get($path.'/preview')->assertRedirect('/login');
        $cashier = User::factory()->create(['role' => 'cashier', 'tenant_id' => $owner->tenant_id]);
        $this->signIn($cashier)->get($path.'/preview')->assertForbidden();
        $this->patchJson($path.'/publication', ['published' => true, 'lock_version' => 1])->assertForbidden();
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('listing.preview', null)->where('listing.action', null));
    }

    public function test_identifiers_are_unique_across_both_columns_within_tenant_but_not_globally(): void
    {
        $a = User::factory()->owner()->create();
        $b = User::factory()->owner()->create();
        $this->signIn($a)->post('/shop/products', $this->data())->assertRedirect();
        $this->postJson('/shop/products', $this->data(['sku' => '12345', 'barcode' => 'OTHER']))->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->postJson('/shop/products', $this->data(['sku' => 'OTHER', 'barcode' => 'coffee']))->assertUnprocessable();
        $this->postJson('/shop/products', $this->data(['sku' => 'SAME', 'barcode' => 'same']))->assertUnprocessable();
        $this->signIn($b)->post('/shop/products', $this->data())->assertRedirect();
        $this->assertDatabaseCount('products', 2);
    }

    public function test_cross_tenant_bindings_and_related_ids_and_client_ownership_are_rejected(): void
    {
        $a = User::factory()->owner()->create();
        $b = User::factory()->owner()->create();
        [$category, $supplier, $product] = app(TenantContext::class)->runForUser($b, fn () => [Category::factory()->create(), Supplier::factory()->create(), Product::factory()->create()]);
        $this->signIn($a)->get('/shop/products/'.$product->id)->assertNotFound();
        $this->get('/shop/products/'.$product->id.'/preview')->assertNotFound();
        $this->get('/shop/products/'.$product->id.'/image')->assertNotFound();
        $this->patchJson('/shop/products/'.$product->id.'/publication', ['published' => true, 'lock_version' => 1])->assertNotFound();
        $this->patchJson('/shop/categories/'.$category->id, ['name' => 'Intrusion', 'lock_version' => 1])->assertNotFound();
        $this->patchJson('/shop/suppliers/'.$supplier->id, ['name' => 'Intrusion', 'lock_version' => 1])->assertNotFound();
        $this->postJson('/shop/products', $this->data(['category_id' => $category->id]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/shop/products', $this->data(['tenant_id' => $b->tenant_id]))->assertForbidden();
        $this->postJson('/shop/products', $this->data(['supplier_id' => $supplier->id]))->assertUnprocessable();
        $this->assertDatabaseCount('products', 1);
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_archive_preserves_history_unpublishes_and_forbids_unit_conversion_and_stale_edits(): void
    {
        $owner = User::factory()->owner()->create();
        $product = app(TenantContext::class)->runForUser($owner, function (): Product {
            $product = Product::factory()->create();
            InventoryBatchItem::factory()->create(['product_id' => $product->id, 'qty_remaining' => 0]);

            return $product;
        });
        $original = DB::table('inventory_batch_items')->first();
        $this->signIn($owner)->patchJson('/shop/products/'.$product->id, $this->data(['unit' => 'kg', 'lock_version' => 1]))->assertUnprocessable()->assertJsonValidationErrors('unit');
        $this->post('/shop/products/'.$product->id.'/lifecycle', ['archived' => true, 'lock_version' => 1])->assertRedirect();
        $this->patchJson('/shop/products/'.$product->id, $this->data(['lock_version' => 1]))->assertConflict();
        $this->post('/shop/products/'.$product->id.'/lifecycle', ['archived' => false, 'lock_version' => 2])->assertRedirect();
        $this->assertFalse((bool) DB::table('products')->value('is_published_publicly'));
        $this->assertEquals($original, DB::table('inventory_batch_items')->first());
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('inventory_batch_items', 1);
    }

    public function test_quota_counts_archived_products_and_zero_missing_over_capacity_snapshots_deny_growth(): void
    {
        $owner = User::factory()->owner()->create();
        $tenant = $owner->tenant;
        foreach ([0, 1] as $limit) {
            $snapshot = $tenant->plan_snapshot_json;
            $snapshot['max_products'] = $limit;
            $tenant->forceFill(['plan_snapshot_json' => $snapshot])->save();
            $this->signIn($owner)->postJson('/shop/products', $this->data())->assertStatus($limit === 0 ? 409 : 302);
        }
        $id = DB::table('products')->value('id');
        $this->post('/shop/products/'.$id.'/lifecycle', ['archived' => true, 'lock_version' => 1])->assertRedirect();
        $this->postJson('/shop/products', $this->data(['sku' => 'EXTRA', 'barcode' => null]))->assertConflict();
        $this->assertDatabaseCount('products', 1);
        $snapshot['max_products'] = 0;
        $tenant->forceFill(['plan_snapshot_json' => $snapshot])->save();
        $this->postJson('/shop/products/'.$id.'/lifecycle', ['archived' => false, 'lock_version' => 2])->assertConflict();
        $tenant->forceFill(['plan_snapshot_json' => null])->save();
        $this->signIn($owner->fresh())->postJson('/shop/products', $this->data())->assertForbidden();
    }

    public static function roles(): array
    {
        return ['owner' => ['owner', true, true], 'manager' => ['manager', true, true], 'cashier' => ['cashier', false, false], 'storekeeper' => ['storekeeper', false, true], 'accountant' => ['accountant', false, false], 'platform' => ['super_admin', false, false]];
    }

    #[DataProvider('roles')]
    public function test_catalog_and_supplier_writes_follow_approved_six_role_matrix(string $role, bool $catalog, bool $supplier): void
    {
        $actor = $role === 'super_admin' ? User::factory()->superAdmin()->create(['is_platform_admin' => true]) : User::factory()->create(['role' => $role]);
        $this->signIn($actor)->postJson('/shop/products', $this->data())->assertStatus($catalog ? 302 : 403);
        $this->postJson('/shop/suppliers', ['name' => 'Supplier'])->assertStatus($supplier ? 302 : 403);
        if ($role === 'manager') {
            $this->get('/shop/products')->assertInertia(fn (Assert $page) => $page->where('capacity', null)->where('permissions.manage', true));
        }
        if ($role === 'cashier') {
            $this->get('/shop/products')->assertInertia(fn (Assert $page) => $page->where('permissions.manage', false)->where('permissions.import', false)->where('capacity', null)->missing('products.data.0.purchase_cost'));
            $this->get('/shop/suppliers')->assertForbidden();
        }
    }

    public function test_deny_restrictions_publication_entitlement_and_invalid_values_are_enforced(): void
    {
        $owner = User::factory()->owner()->create(['permissions_json' => ['schema_version' => 1, 'denied' => ['catalog.publish']]]);
        $this->signIn($owner)->postJson('/shop/products', $this->data(['is_published_publicly' => true]))->assertForbidden();
        foreach ([['selling_price' => '0.001'], ['selling_price' => '1e3'], ['selling_price' => '-1'], ['selling_price' => '10000000000.00'], ['unit' => 'unknown'], ['low_stock_threshold' => 10], ['parameters_json' => ['purchase_cost' => 1]], ['specifications' => [['key' => 'Purchase Cost', 'value' => '1']]]] as $override) {
            $this->postJson('/shop/products', $this->data($override))->assertUnprocessable();
        }
        $this->assertDatabaseCount('products', 0);
        $owner->forceFill(['permissions_json' => ['schema_version' => 1, 'denied' => ['catalog.manage']]])->save();
        $this->signIn($owner->fresh())->postJson('/shop/products', $this->data())->assertForbidden();
    }

    public function test_catalog_pagination_filters_dashboard_and_public_archive_privacy(): void
    {
        $owner = User::factory()->owner()->create();
        $products = app(TenantContext::class)->runForUser($owner, fn () => Product::factory()->count(23)->create(['category_id' => null]));
        $this->signIn($owner)->get('/shop/products')->assertInertia(fn (Assert $page) => $page->has('products.data', 20)->where('products.total', 23));
        $this->get('/shop/products?search='.$products[0]->sku.'&sort=selling_price&direction=desc')->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
        $this->get('/shop/products?sort=invalid')->assertSessionHasErrors('sort');
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('catalog.products', 23)->where('capacity.product_limit', 100)->missing('profit')->missing('costs'));
        $this->post('/shop/products/'.$products[0]->id.'/lifecycle', ['archived' => true, 'lock_version' => 1])->assertRedirect();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('stats.products', 22));
    }

    public function test_non_http_service_requires_context_and_rechecks_actor_state(): void
    {
        $owner = User::factory()->owner()->create();
        $owner->forceFill(['is_active' => false])->save();
        $this->expectException(HttpException::class);
        app(TenantContext::class)->runForTenant($owner->tenant, fn () => app(CatalogService::class)->product($owner, $this->data()));
    }

    public function test_archiving_related_categories_and_suppliers_keeps_all_historical_foreign_keys(): void
    {
        $owner = User::factory()->owner()->create();
        [$category, $supplier, $product, $batch] = app(TenantContext::class)->runForUser($owner, function (): array {
            $category = Category::factory()->create();
            $supplier = Supplier::factory()->create();
            $product = Product::factory()->create(['category_id' => $category->id]);
            $batch = InventoryBatch::factory()->create(['supplier_id' => $supplier->id]);

            return [$category, $supplier, $product, $batch];
        });
        $this->signIn($owner)->post('/shop/categories/'.$category->id.'/lifecycle', ['archived' => true, 'lock_version' => 1])->assertRedirect();
        $this->post('/shop/suppliers/'.$supplier->id.'/lifecycle', ['archived' => true, 'lock_version' => 1])->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'category_id' => $category->id]);
        $this->assertDatabaseHas('inventory_batches', ['id' => $batch->id, 'supplier_id' => $supplier->id]);
        $this->postJson('/shop/products', $this->data(['category_id' => $category->id]))->assertUnprocessable();
    }

    public function test_cashier_dto_excludes_legacy_private_parameters_and_only_exposes_validated_catalog_specifications(): void
    {
        $owner = User::factory()->owner()->create();
        $product = app(TenantContext::class)->runForUser($owner, fn () => Product::factory()->create(['parameters_json' => ['purchase_price' => 'SECRET_PRICE', 'internal' => 'SECRET_INTERNAL']]));
        $this->signIn($owner)->patch('/shop/products/'.$product->id, $this->data(['lock_version' => 1]))->assertRedirect();
        $stored = json_decode(DB::table('products')->value('parameters_json'), true);
        $this->assertSame('SECRET_PRICE', $stored['purchase_price']);
        $cashier = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'cashier']);
        $response = $this->signIn($cashier)->get('/shop/products/'.$product->id)->assertInertia(fn (Assert $page) => $page->where('product.specifications', [['key' => 'Color', 'value' => 'Brown']])->missing('product.parameters_json'));
        $props = json_encode($response->viewData('page')['props']);
        $this->assertStringNotContainsString('SECRET_PRICE', $props);
        $this->assertStringNotContainsString('SECRET_INTERNAL', $props);
    }

    public function test_suspended_and_expired_tenants_cannot_write_and_expired_read_scope_remains_restricted(): void
    {
        $owner = User::factory()->owner()->create();
        $this->signIn($owner);
        $owner->tenant->forceFill(['assignment_ends_at' => now()->subSecond()])->save();
        $this->get('/shop/products')->assertOk();
        $this->postJson('/shop/products', $this->data())->assertForbidden();
        $manager = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'manager']);
        $this->signIn($manager)->get('/shop/products')->assertForbidden();
        $owner->tenant->forceFill(['status' => 'suspended'])->save();
        $this->signIn($owner)->get('/shop/products')->assertForbidden();
        $this->assertDatabaseCount('products', 0);
    }

    public function test_long_category_names_fit_portable_slug_storage_and_unicode_text_is_preserved(): void
    {
        $owner = User::factory()->owner()->create();
        $this->signIn($owner)->post('/shop/categories', ['name' => str_repeat('A', 255)])->assertRedirect();
        $this->assertLessThanOrEqual(255, strlen(DB::table('categories')->value('slug')));
        $this->post('/shop/products', $this->data(['name' => 'ቡና / Buna', 'description' => 'Ibsa መግለጫ']))->assertRedirect();
        $this->assertDatabaseHas('products', ['name' => 'ቡና / Buna', 'description' => 'Ibsa መግለጫ']);
    }
}
