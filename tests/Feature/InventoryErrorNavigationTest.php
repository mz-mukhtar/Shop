<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockCountService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InventoryErrorNavigationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array{User,array<string,mixed>} */
    private function fixture(string $role = 'storekeeper'): array
    {
        $actor = User::factory()->create(['role' => $role]);
        $payload = $this->withinTenant($actor->tenant, function (): array {
            $supplier = Supplier::factory()->create();
            $product = Product::factory()->create(['unit' => 'pcs']);

            return ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-15',
                'transport_total' => '0', 'labor_total' => '0', 'lines' => [['product_id' => $product->id, 'unit' => 'pcs', 'quantity' => '2', 'unit_purchase_cost' => '10', 'stock_status' => 'saleable']]];
        });
        $this->actingAs($actor)->withSession(['auth_version' => $actor->session_version]);

        return [$actor, $payload];
    }

    private function draft(User $actor, array $payload): InventoryReceipt
    {
        return $this->withinTenant($actor->tenant, fn () => app(InventoryService::class)->draft($actor, $payload));
    }

    private function countDraft(User $actor, array $payload): StockCount
    {
        return $this->withinTenant($actor->tenant, fn () => app(StockCountService::class)->create($actor, ['products' => [$payload['lines'][0]['product_id']]]));
    }

    private function assertRejected(TestResponse $response, string $destination, string $message): void
    {
        $response->assertRedirect($destination)->assertSessionHasErrors(['operation' => $message]);
        $this->assertDatabaseCount('inventory_batches', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $response->assertSessionMissing('status');
    }

    public function test_stale_receipt_version_returns_to_its_detail_for_a_storekeeper(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $response = $this->post(route('shop.receipts.post', $receipt), ['operation_key' => (string) Str::uuid(), 'lock_version' => 2, 'confirmed' => true]);
        $this->assertRejected($response, route('shop.receipts.show', $receipt), 'inventory.conflict');
        $this->get($response->headers->get('Location'))->assertOk();
        $this->assertDatabaseHas('inventory_receipts', ['id' => $receipt->id, 'status' => 'draft', 'lock_version' => 1]);
    }

    public function test_conflicting_draft_key_returns_to_receiving_without_duplicate_stock(): void
    {
        [$actor, $payload] = $this->fixture();
        $this->draft($actor, $payload);
        $response = $this->post(route('shop.receipts.store'), array_replace($payload, ['labor_total' => '1']));
        $this->assertRejected($response, route('shop.receipts.create'), 'inventory.key_conflict');
        $this->assertDatabaseCount('inventory_receipts', 1);
    }

    public function test_conflicting_post_key_returns_to_the_requested_receipt(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $response = $this->post(route('shop.receipts.post', $receipt), ['operation_key' => $payload['operation_key'], 'lock_version' => 1, 'confirmed' => true]);
        $this->assertRejected($response, route('shop.receipts.show', $receipt), 'inventory.key_conflict');
        $this->assertDatabaseCount('tenant_operations', 1);
    }

    public function test_receipt_rate_limit_returns_to_receiving_without_creating_a_draft(): void
    {
        [, $payload] = $this->fixture();
        for ($i = 0; $i < 20; $i++) {
            $this->postJson(route('shop.receipts.store'), [])->assertUnprocessable();
        }
        $response = $this->post(route('shop.receipts.store'), $payload);
        $this->assertRejected($response, route('shop.receipts.create'), 'authui.throttled');
        $this->assertDatabaseCount('inventory_receipts', 0);
    }

    public function test_stale_count_submission_returns_to_the_count_without_changing_observations(): void
    {
        [$actor, $payload] = $this->fixture();
        $count = $this->countDraft($actor, $payload);
        $line = DB::table('stock_count_lines')->sole();
        $response = $this->post(route('shop.counts.submit', $count), ['lock_version' => 2, 'lines' => [['id' => $line->id, 'actual' => '3']]]);
        $this->assertRejected($response, route('shop.counts.show', $count), 'inventory.conflict');
        $this->assertDatabaseHas('stock_count_lines', ['id' => $line->id, 'actual_milli' => null]);
        $this->assertDatabaseHas('stock_counts', ['id' => $count->id, 'status' => 'draft']);
    }

    public function test_stale_count_review_returns_to_the_count_without_reviewing_it(): void
    {
        [$actor, $payload] = $this->fixture('manager');
        $count = $this->countDraft($actor, $payload);
        $line = DB::table('stock_count_lines')->sole();
        $this->withinTenant($actor->tenant, fn () => app(StockCountService::class)->submit($actor, $count->id, ['lock_version' => 1, 'lines' => [['id' => $line->id, 'actual' => '0']]]));
        $response = $this->post(route('shop.counts.review', $count), ['lock_version' => 1]);
        $this->assertRejected($response, route('shop.counts.show', $count), 'inventory.conflict');
        $this->assertDatabaseHas('stock_counts', ['id' => $count->id, 'status' => 'submitted', 'reviewer_id' => null]);
    }

    /** Exercise exceptions which read-only pages do not naturally throw, through the real web handler. */
    private function failureRoute(string $name, int $status, ?Closure $before = null, string $message = 'inventory.conflict'): string
    {
        Route::match(['GET', 'POST'], '/_test/inventory-error/{receipt?}/{count?}', function () use ($status, $before, $message): never {
            if ($before) {
                $before();
            }
            abort($status, $message, ['Retry-After' => '37', 'X-RateLimit-Limit' => '20', 'X-RateLimit-Remaining' => '0']);
        })->middleware(['web', 'auth', 'verified', 'tenant'])->name($name);

        return '/_test/inventory-error';
    }

    public static function destinations(): array
    {
        return [
            'receiving form' => ['shop.receipts.store', 'shop.receipts.create', 'storekeeper'],
            'receipt form GET' => ['shop.receipts.create', 'shop.receipts.index', 'storekeeper'],
            'receipt list' => ['shop.receipts.index', 'shop.inventory.index', 'storekeeper'],
            'count creation' => ['shop.counts.store', 'shop.counts.index', 'storekeeper'],
            'count list' => ['shop.counts.index', 'shop.inventory.index', 'storekeeper'],
            'stock detail' => ['shop.inventory.show', 'shop.inventory.index', 'storekeeper'],
            'movements' => ['shop.movements.index', 'shop.inventory.index', 'storekeeper'],
            'overview' => ['shop.inventory.index', 'shop.home', 'storekeeper'],
            'catalog' => ['shop.products.store', 'shop.products.index', 'owner'],
            'categories' => ['shop.categories.store', 'shop.categories.index', 'owner'],
            'suppliers' => ['shop.suppliers.store', 'shop.suppliers.index', 'storekeeper'],
            'imports' => ['shop.imports.commit', 'shop.imports.index', 'owner'],
            'staff' => ['shop.staff.store', 'shop.staff.index', 'owner'],
            'settings' => ['shop.settings.update', 'shop.settings', 'owner'],
        ];
    }

    #[DataProvider('destinations')]
    public function test_known_destinations_preserve_failures_without_redirect_loops(string $source, string $destination, string $role): void
    {
        $this->fixture($role);
        foreach ([409, 429] as $status) {
            $path = $this->failureRoute($source, $status);
            $response = $this->get($path, ['Referer' => 'https://untrusted.example/']);
            $this->assertRejected($response, route($destination), $status === 429 ? 'authui.throttled' : 'inventory.conflict');
            $response->assertHeader('Retry-After', '37')->assertHeader('X-RateLimit-Remaining', '0');
            $this->get($response->headers->get('Location'))->assertOk();
            $this->assertNull(app(TenantContext::class)->get());
        }
    }

    public function test_real_rate_limits_preserve_headers_and_reach_authorized_receipt_and_count_details(): void
    {
        [$actor, $payload] = $this->fixture('manager');
        $receipt = $this->draft($actor, $payload);
        $count = $this->countDraft($actor, $payload);
        for ($i = 0; $i < 20; $i++) {
            $this->postJson(route('shop.receipts.store'), [])->assertUnprocessable();
        }
        foreach (['shop.receipts.post' => ['receipt' => $receipt], 'shop.counts.submit' => ['count' => $count], 'shop.counts.review' => ['count' => $count]] as $name => $parameters) {
            $response = $this->post(route($name, $parameters));
            $show = str_starts_with($name, 'shop.receipts.') ? 'shop.receipts.show' : 'shop.counts.show';
            $this->assertRejected($response, route($show, $parameters), 'authui.throttled');
            $response->assertHeader('Retry-After')->assertHeader('X-RateLimit-Remaining', '0');
            $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
            $this->withCookie(config('session.cookie'), session()->getId())->get($response->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
                ->where('errors.operation', 'authui.throttled')->where('operationRetryAfter', $response->headers->get('Retry-After')));
        }
        $this->assertDatabaseHas('inventory_receipts', ['id' => $receipt->id, 'status' => 'draft']);
        $this->assertDatabaseHas('stock_counts', ['id' => $count->id, 'status' => 'draft']);
    }

    public function test_inertia_conflict_is_a_failed_form_redirect_not_a_protocol_location_response(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $response = $this->withSession(['status' => 'inventory.posted'])->post(route('shop.receipts.post', $receipt), [
            'operation_key' => (string) Str::uuid(), 'lock_version' => 9, 'confirmed' => true,
            'return_to' => 'https://untrusted.example/',
        ], ['X-Inertia' => 'true', 'Referer' => 'https://untrusted.example/']);
        $this->assertRejected($response, route('shop.receipts.show', $receipt), 'inventory.conflict');
        $response->assertStatus(303)->assertHeaderMissing('X-Inertia-Location');
        $next = $this->withCookie(config('session.cookie'), session()->getId())->get($response->headers->get('Location'));
        $next->assertInertia(fn (Assert $page) => $page
            ->component('Shop/Inventory/ReceiptShow')->where('errors.operation', 'inventory.conflict')->where('status', null));
    }

    public function test_json_failures_keep_http_status_messages_and_retry_headers(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $this->postJson(route('shop.receipts.post', $receipt), ['operation_key' => (string) Str::uuid(), 'lock_version' => 9, 'confirmed' => true])
            ->assertConflict()->assertJsonPath('message', 'inventory.conflict')->assertHeaderMissing('Location');
        $path = $this->failureRoute('shop.receipts.store', 429);
        $this->postJson($path)->assertStatus(429)->assertHeader('Retry-After', '37')->assertHeaderMissing('Location');
        $this->assertDatabaseCount('inventory_batches', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_inertia_asset_version_and_location_responses_are_not_business_exceptions(): void
    {
        $this->fixture();
        $response = $this->get(route('shop.inventory.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'outdated-assets']);
        $response->assertStatus(409)->assertHeader('X-Inertia-Location', route('shop.inventory.index'))->assertSessionHasNoErrors();
        Route::get('/_test/location', fn () => Inertia::location(route('shop.inventory.index')))->middleware('web')->name('shop.protocol');
        $this->get('/_test/location', ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('shop.inventory.index'))->assertSessionHasNoErrors();
    }

    public function test_unknown_routes_and_other_http_errors_do_not_redirect_to_staff(): void
    {
        $this->fixture();
        foreach ([401, 403, 404, 409, 419, 429] as $status) {
            foreach (['shop.unknown', 'shop.staff.unknown'] as $name) {
                $path = $this->failureRoute($name, $status);
                $this->post($path)->assertStatus($status)->assertHeaderMissing('Location')->assertSessionHasNoErrors();
            }
        }
    }

    public function test_cross_tenant_receipt_and_count_ids_stay_hidden_even_when_throttled(): void
    {
        [$other, $otherPayload] = $this->fixture();
        $receipt = $this->draft($other, $otherPayload);
        $count = $this->countDraft($other, $otherPayload);
        $this->fixture();
        foreach (['shop.receipts.post' => $receipt, 'shop.counts.submit' => $count] as $name => $resource) {
            $this->post(route($name, $resource))->assertNotFound()->assertHeaderMissing('Location');
        }
        for ($i = 0; $i < 18; $i++) {
            $this->postJson(route('shop.receipts.store'), [])->assertUnprocessable();
        }
        foreach (['shop.receipts.post' => $receipt, 'shop.counts.submit' => $count] as $name => $resource) {
            $this->post(route($name, $resource))->assertStatus(429)->assertHeaderMissing('Location')->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('inventory_batches', 0);
    }

    public function test_cashiers_and_storekeepers_do_not_gain_receiving_review_or_staff_access(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $count = $this->countDraft($actor, $payload);
        $this->get(route('shop.staff.index'))->assertForbidden();
        $this->post(route('shop.counts.review', $count), ['lock_version' => 1])->assertForbidden();
        $cashier = User::factory()->create(['tenant_id' => $actor->tenant_id, 'role' => 'cashier']);
        $this->actingAs($cashier)->withSession(['auth_version' => $cashier->session_version]);
        $this->post(route('shop.receipts.post', $receipt), ['operation_key' => (string) Str::uuid(), 'lock_version' => 9, 'confirmed' => true])->assertForbidden();
        $this->get(route('shop.inventory.index'))->assertInertia(fn (Assert $page) => $page
            ->where('costs', false));
        $this->assertDatabaseCount('inventory_batches', 0);
    }

    public function test_lost_destination_capability_uses_account_page_without_resource_disclosure(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $path = $this->failureRoute('shop.receipts.post', 409, fn () => User::whereKey($actor->id)->update([
            'permissions_json' => json_encode(['schema_version' => 1, 'denied' => ['costs.view']]),
        ]));
        $response = $this->post($path.'/'.$receipt->id);
        $this->assertRejected($response, route('account.show'), 'inventory.conflict');
        $this->get($response->headers->get('Location'))->assertOk();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_an_identical_post_replay_remains_successful_and_does_not_double_stock(): void
    {
        [$actor, $payload] = $this->fixture();
        $receipt = $this->draft($actor, $payload);
        $post = ['operation_key' => (string) Str::uuid(), 'lock_version' => 1, 'confirmed' => true];
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('shop.receipts.post', $receipt), $post)->assertRedirect(route('shop.receipts.show', $receipt))->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('inventory_batches', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(2000, (int) DB::table('inventory_batch_items')->value('qty_remaining_milli'));
    }

    public function test_session_revocation_during_an_inventory_failure_uses_the_existing_forbidden_response(): void
    {
        [$actor] = $this->fixture();
        $path = $this->failureRoute('shop.receipts.store', 409, fn () => $actor->forceFill(['role' => 'cashier'])->save());
        $this->post($path)->assertForbidden()->assertHeaderMissing('Location')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_batches', 0);
    }

    public function test_suspended_tenant_cannot_receive_an_inventory_destination_after_a_failure(): void
    {
        [$actor] = $this->fixture();
        $path = $this->failureRoute('shop.receipts.store', 409, fn () => $actor->tenant->forceFill(['status' => 'suspended'])->save());
        $response = $this->post($path);
        $this->assertRejected($response, route('account.show'), 'inventory.conflict');
        $this->get($response->headers->get('Location'))->assertOk();
        $this->get(route('shop.inventory.index'))->assertForbidden();
    }

    public function test_platform_conflicts_keep_their_existing_destinations_without_tenant_impersonation(): void
    {
        $platform = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $tenant = Tenant::factory()->create();
        $this->actingAs($platform)->withSession(['auth_version' => $platform->session_version]);
        Route::post('/_test/platform/{tenant}', fn (): never => abort(409, 'adminui.conflict'))
            ->middleware(['web', 'auth', 'verified', 'platform'])->name('platform.shops.status');
        $this->post('/_test/platform/'.$tenant->id)->assertRedirect(route('platform.shops.show', $tenant))
            ->assertSessionHasErrors(['operation' => 'adminui.conflict']);
        $this->assertNull(app(TenantContext::class)->get());
        Route::post('/_test/provision', fn (): never => abort(429, '', ['Retry-After' => '30']))
            ->middleware(['web', 'auth', 'verified', 'platform'])->name('platform.shops.store');
        $this->post('/_test/provision')->assertRedirect(route('platform.shops.create'))
            ->assertHeader('Retry-After', '30')->assertSessionHasErrors(['operation' => 'authui.throttled']);
    }

    public function test_existing_catalog_and_staff_failure_messages_survive_the_redirect(): void
    {
        $this->fixture('owner');
        foreach (['shop.products.store' => 'catalogui.conflict', 'shop.staff.store' => 'adminui.conflict'] as $name => $message) {
            $path = $this->failureRoute($name, 409, message: $message);
            $this->post($path)->assertSessionHasErrors(['operation' => $message]);
        }
    }
}
