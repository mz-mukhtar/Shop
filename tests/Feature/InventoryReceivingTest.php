<?php

namespace Tests\Feature;

use App\Models\InventoryBatchItem;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryQuery;
use App\Services\InventoryService;
use App\Services\PublicDirectoryQuery;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventoryReceivingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function fixture(): array
    {
        $actor = User::factory()->owner()->create();
        $data = $this->withinTenant($actor->tenant, function (): array {
            $supplier = Supplier::factory()->create();
            $products = [Product::factory()->create(['unit' => 'pcs']), Product::factory()->create(['unit' => 'kg'])];

            return ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-15', 'reference_no' => 'TEST-1', 'transport_total' => '0.01', 'labor_total' => '0.02',
                'lines' => [['product_id' => $products[0]->id, 'unit' => 'pcs', 'quantity' => '2', 'unit_purchase_cost' => '10.0000', 'stock_status' => 'saleable'], ['product_id' => $products[1]->id, 'unit' => 'kg', 'quantity' => '0.125', 'unit_purchase_cost' => '80.0000', 'stock_status' => 'quarantined']]];
        });
        $this->actingAs($actor)->withSession(['auth_version' => $actor->session_version]);

        return [$actor, $data];
    }

    private function draft(User $actor, array $data): InventoryReceipt
    {
        return app(TenantContext::class)->runForUser($actor, fn () => app(InventoryService::class)->draft($actor, $data));
    }

    public function test_draft_preview_post_and_movement_conservation_with_no_legacy_counter(): void
    {
        [$actor, $data] = $this->fixture();
        $this->post('/shop/receipts', $data)->assertRedirect();
        $this->assertDatabaseCount('inventory_batch_items', 0);
        $receipt = DB::table('inventory_receipts')->sole();
        $this->get('/shop/receipts/'.$receipt->id)->assertInertia(fn (Assert $page) => $page->component('Shop/Inventory/ReceiptShow')->where('receipt.landed', '30.0300')->where('receipt.lines.0.transport', '0.0067'));
        $key = (string) Str::uuid();
        $this->post('/shop/receipts/'.$receipt->id.'/post', ['operation_key' => $key, 'lock_version' => 1, 'confirmed' => true])->assertRedirect();
        $this->assertDatabaseCount('inventory_batches', 1);
        $items = DB::table('inventory_batch_items')->orderBy('id')->get();
        $this->assertSame([2000, 125], $items->pluck('qty_remaining_milli')->map(fn ($value) => (int) $value)->all());
        $this->assertSame([null, null], $items->pluck('qty_remaining')->all());
        $this->assertSame([67, 33], $items->pluck('transport_remaining_cost4')->map(fn ($value) => (int) $value)->all());
        $this->assertSame(300000, (int) DB::table('stock_movements')->sum('purchase_delta_cost4'));
        $this->assertSame(100, (int) DB::table('stock_movements')->sum('transport_delta_cost4'));
        $this->assertSame(200, (int) DB::table('stock_movements')->sum('labor_delta_cost4'));
        $this->withinTenant($actor->tenant, function (): void {
            foreach (InventoryBatchItem::all() as $item) {
                app(InventoryQuery::class)->reconcile($item);
            }
        });
        $this->post('/shop/receipts/'.$receipt->id.'/post', ['operation_key' => $key, 'lock_version' => 1, 'confirmed' => true])->assertRedirect();
        $this->assertDatabaseCount('stock_movements', 2);
        $this->get('/shop/inventory')->assertInertia(fn (Assert $page) => $page->component('Shop/Inventory/Index')->has('products.data', 2));
        $this->get('/shop/inventory/'.$data['lines'][1]['product_id'])->assertInertia(fn (Assert $page) => $page->where('balance.available', '0.000')->where('balance.quarantined', '0.125'));
    }

    public function test_draft_edit_cancel_replay_and_archived_replacement(): void
    {
        [$owner,$data] = $this->fixture();
        $receipt = $this->draft($owner, $data);
        $path = '/shop/receipts/'.$receipt->id;
        DB::table('suppliers')->where('id', $data['supplier_id'])->update(['archived_at' => now()]);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('invalidSelection', true)->where('postUrl', null));
        $this->get($path.'/edit')->assertInertia(fn (Assert $page) => $page->where('draft.received_date', $data['received_date']));
        $data['supplier_id'] = $this->withinTenant($owner->tenant, fn () => Supplier::factory()->create()->id);
        $data['operation_key'] = (string) Str::uuid();
        $data['lock_version'] = 1;
        $this->patch($path, $data)->assertRedirect($path);
        $this->patch($path, $data)->assertRedirect($path);
        $this->patchJson($path, array_replace($data, ['labor_total' => '5']))->assertConflict();
        $cancel = ['operation_key' => (string) Str::uuid(), 'lock_version' => 2, 'confirmed' => true];
        $this->post($path.'/cancel', $cancel)->assertRedirect($path);
        $this->post($path.'/cancel', $cancel)->assertRedirect($path);
        $this->assertDatabaseHas('inventory_receipts', ['id' => $receipt->id, 'status' => 'cancelled', 'actor_id' => $owner->id, 'lock_version' => 3]);
        $this->assertDatabaseHas('tenant_operations', ['kind' => 'receipt.cancel', 'actor_id' => $owner->id, 'result_id' => $receipt->id]);
        foreach (['inventory_batches', 'inventory_batch_items', 'stock_movements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_business_date_switches_at_midnight_in_addis(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 20:00:00', 'UTC'));
        $this->fixture();
        foreach (['20:59:59' => '2026-11-15', '21:00:00' => '2026-11-16'] as $time => $expected) {
            $this->travelTo(Carbon::parse('2026-11-15 '.$time, 'UTC'));
            $this->get('/shop/receipts/create')->assertInertia(fn (Assert $page) => $page->where('today', $expected)->has('products', 0));
        }
    }

    public function test_changed_payload_or_actor_cannot_reuse_an_operation_key(): void
    {
        [$actor, $data] = $this->fixture();
        $this->draft($actor, $data);
        $this->postJson('/shop/receipts', array_replace($data, ['labor_total' => '2.00']))->assertConflict();
        $manager = User::factory()->create(['tenant_id' => $actor->tenant_id, 'role' => 'manager']);
        $this->actingAs($manager)->withSession(['auth_version' => $manager->session_version])->postJson('/shop/receipts', $data)->assertConflict();
        $this->assertDatabaseCount('inventory_receipts', 1);
    }

    public function test_cross_tenant_references_and_route_probes_are_rejected(): void
    {
        [$actor, $data] = $this->fixture();
        $receipt = $this->draft($actor, $data);
        $foreign = User::factory()->owner()->create();
        [$supplier, $product] = $this->withinTenant($foreign->tenant, fn () => [Supplier::factory()->create(), Product::factory()->create(['unit' => 'pcs'])]);
        $this->postJson('/shop/receipts', array_replace($data, ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id]))->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $data['lines'][0]['product_id'] = $product->id;
        $data['operation_key'] = (string) Str::uuid();
        $this->postJson('/shop/receipts', $data)->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/shop/receipts', $data + ['tenant_id' => $foreign->tenant_id])->assertForbidden();
        $this->actingAs($foreign)->withSession(['auth_version' => $foreign->session_version])->get('/shop/receipts/'.$receipt->id)->assertNotFound();
        $this->assertDatabaseCount('inventory_batch_items', 0);
    }

    public function test_post_rechecks_archive_units_subscription_and_account_permissions(): void
    {
        [$actor, $data] = $this->fixture();
        $receipt = $this->draft($actor, $data);
        $post = ['operation_key' => (string) Str::uuid(), 'lock_version' => 1, 'confirmed' => true];
        DB::table('products')->where('id', $data['lines'][0]['product_id'])->update(['archived_at' => now()]);
        $this->postJson('/shop/receipts/'.$receipt->id.'/post', $post)->assertUnprocessable();
        DB::table('products')->where('id', $data['lines'][0]['product_id'])->update(['archived_at' => null, 'unit' => 'kg']);
        $this->postJson('/shop/receipts/'.$receipt->id.'/post', $post)->assertUnprocessable();
        DB::table('products')->where('id', $data['lines'][0]['product_id'])->update(['unit' => 'pcs']);
        $actor->tenant->forceFill(['assignment_ends_at' => now()->subSecond()])->save();
        $this->postJson('/shop/receipts/'.$receipt->id.'/post', $post)->assertForbidden();
        $this->assertDatabaseCount('inventory_batches', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_forced_movement_failure_rolls_back_entire_post_and_allows_retry(): void
    {
        [$actor, $data] = $this->fixture();
        $receipt = $this->draft($actor, $data);
        $key = (string) Str::uuid();
        $fail = true;
        StockMovement::creating(function () use (&$fail): void {
            if ($fail) {
                throw new \RuntimeException('Synthetic movement failure');
            }
        });
        try {
            try {
                app(TenantContext::class)->runForUser($actor, fn () => app(InventoryService::class)->post($actor, $receipt->id, 1, $key));
                $this->fail('Posting should fail');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Synthetic movement failure', $exception->getMessage());
            }
            $this->assertDatabaseCount('inventory_batches', 0);
            $this->assertDatabaseCount('stock_movements', 0);
            $this->assertDatabaseMissing('tenant_operations', ['operation_key' => $key]);
            $fail = false;
            app(TenantContext::class)->runForUser($actor, fn () => app(InventoryService::class)->post($actor, $receipt->id, 1, $key));
            $this->assertDatabaseCount('stock_movements', 2);
        } finally {
            $fail = false;
        }
    }

    public static function roles(): array
    {
        return [['owner', true, true], ['manager', true, true], ['storekeeper', true, true], ['cashier', false, false], ['accountant', false, true], ['super_admin', false, false]];
    }

    #[DataProvider('roles')]
    public function test_role_matrix_and_private_cost_dtos(string $role, bool $receive, bool $costs): void
    {
        [$owner, $data] = $this->fixture();
        $actor = User::factory()->create(['tenant_id' => $role === 'super_admin' ? null : $owner->tenant_id, 'role' => $role]);
        $this->actingAs($actor)->withSession(['auth_version' => $actor->session_version]);
        if ($receive) {
            $this->post('/shop/receipts', $data)->assertRedirect();
        } else {
            $this->postJson('/shop/receipts', $data)->assertForbidden();
        }
        if ($role !== 'super_admin') {
            $this->get('/shop/inventory')->assertInertia(function (Assert $page) use ($costs): void {
                $page->where('costs', $costs);
                if (! $costs) {
                    $page->missing('products.data.0.value');
                }
            });
        }
    }

    public function test_invalid_zero_weight_and_precision_inputs_do_not_create_stock(): void
    {
        [$actor, $data] = $this->fixture();
        $data['lines'][0]['quantity'] = '1.5';
        $this->postJson('/shop/receipts', $data)->assertUnprocessable();
        $data['lines'][0]['quantity'] = '1';
        foreach ($data['lines'] as &$line) {
            $line['unit_purchase_cost'] = '0';
            $line['zero_cost_acknowledged'] = true;
        }
        unset($line);
        $this->postJson('/shop/receipts', $data)->assertUnprocessable();
        $this->assertDatabaseCount('inventory_receipts', 0);
    }

    public function test_posted_costs_are_private_and_public_quarantine_does_not_become_available(): void
    {
        [$owner, $data] = $this->fixture();
        $receipt = $this->draft($owner, $data);
        $key = (string) Str::uuid();
        app(TenantContext::class)->runForUser($owner, fn () => app(InventoryService::class)->post($owner, $receipt->id, 1, $key));
        $cashier = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'cashier']);
        $this->actingAs($cashier)->withSession(['auth_version' => $cashier->session_version]);
        $this->get('/shop/inventory/'.$data['lines'][0]['product_id'])->assertInertia(fn (Assert $page) => $page->missing('batches.data.0.purchase')->missing('batches.data.0.transport')->missing('batches.data.0.labor')->where('balance.available', '2'));
        $this->get('/shop/stock-movements')->assertInertia(fn (Assert $page) => $page->missing('movements.data.0.purchase')->missing('movements.data.0.transport')->missing('movements.data.0.labor'));
        $this->get('/shop/receipts/'.$receipt->id)->assertForbidden();
        $products = app(PublicDirectoryQuery::class)->home()['shops']['data'][0]['products'];
        $byId = collect($products)->keyBy('id');
        $this->assertSame('in_stock', $byId[$data['lines'][0]['product_id']]['availability']);
        $this->assertSame('out_of_stock', $byId[$data['lines'][1]['product_id']]['availability']);
        $this->assertArrayNotHasKey('quantity', $byId[$data['lines'][0]['product_id']]);
    }

    public function test_unreconciled_legacy_stock_blocks_new_posting_without_changing_history(): void
    {
        [$owner, $data] = $this->fixture();
        $this->withinTenant($owner->tenant, fn () => InventoryBatchItem::factory()->create(['product_id' => $data['lines'][0]['product_id'], 'qty_received' => 3, 'qty_remaining' => 2]));
        $before = DB::table('inventory_batch_items')->sole();
        $receipt = $this->draft($owner, $data);
        $this->postJson('/shop/receipts/'.$receipt->id.'/post', ['operation_key' => (string) Str::uuid(), 'lock_version' => 1, 'confirmed' => true])->assertConflict();
        $this->assertSame((array) $before, (array) DB::table('inventory_batch_items')->sole());
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_posted_receipt_and_movements_cannot_be_mutated_through_models(): void
    {
        [$owner, $data] = $this->fixture();
        $receipt = $this->draft($owner, $data);
        $this->withinTenant($owner->tenant, function () use ($owner, $receipt): void {
            app(InventoryService::class)->post($owner, $receipt->id, 1, (string) Str::uuid());
            foreach ([InventoryReceipt::findOrFail($receipt->id), StockMovement::firstOrFail(), InventoryBatchItem::firstOrFail()] as $model) {
                try {
                    $model->delete();
                    $this->fail('Posted history must be immutable');
                } catch (HttpException $exception) {
                    $this->assertSame(409, $exception->getStatusCode());
                }
            }
        });
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_catalog_prices_obey_the_new_approved_bound_without_overwriting_on_rejection(): void
    {
        [$owner, $data] = $this->fixture();
        $this->postJson('/shop/products', ['name' => 'Too large', 'sku' => 'TOO-LARGE', 'unit' => 'pcs', 'selling_price' => '100000000.00'])->assertUnprocessable()->assertJsonValidationErrors('selling_price');
        $this->post('/shop/products', ['name' => 'Exact limit', 'sku' => 'LIMIT', 'unit' => 'pcs', 'selling_price' => '99999999.99'])->assertRedirect();
        $this->assertSame(9999999999, (int) DB::table('products')->where('sku', 'LIMIT')->value('selling_price_minor'));
    }

    public function test_fifo_uses_posting_order_and_excludes_quarantined_stock(): void
    {
        [$owner, $data] = $this->fixture();
        $first = $this->draft($owner, $data);
        $this->withinTenant($owner->tenant, fn () => app(InventoryService::class)->post($owner, $first->id, 1, (string) Str::uuid()));
        $this->travel(1)->seconds();
        $data['operation_key'] = (string) Str::uuid();
        $data['received_date'] = '2000-01-01';
        $second = $this->draft($owner, $data);
        $this->withinTenant($owner->tenant, function () use ($owner, $first, $second, $data): void {
            app(InventoryService::class)->post($owner, $second->id, 1, (string) Str::uuid());
            $eligible = app(InventoryQuery::class)->eligible($data['lines'][0]['product_id'], true)->get();
            $this->assertSame([InventoryReceipt::findOrFail($first->id)->batch_id, InventoryReceipt::findOrFail($second->id)->batch_id], $eligible->pluck('batch_id')->all());
            $this->assertSame(0, app(InventoryQuery::class)->eligible($data['lines'][1]['product_id'])->count());
        });
    }

    public function test_last_quantity_bound_is_atomic_and_non_list_input_is_rejected(): void
    {
        [$owner, $data] = $this->fixture();
        $data['lines'] = [array_replace($data['lines'][0], ['quantity' => '1000000', 'unit_purchase_cost' => '0', 'zero_cost_acknowledged' => true])];
        $data['transport_total'] = $data['labor_total'] = '0';
        $first = $this->draft($owner, $data);
        $this->withinTenant($owner->tenant, fn () => app(InventoryService::class)->post($owner, $first->id, 1, (string) Str::uuid()));
        $data['operation_key'] = (string) Str::uuid();
        $data['lines'][0]['quantity'] = '1';
        $second = $this->draft($owner, $data);
        $this->postJson('/shop/receipts/'.$second->id.'/post', ['operation_key' => (string) Str::uuid(), 'lock_version' => 1, 'confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(1000000000, (int) DB::table('inventory_batch_items')->value('qty_remaining_milli'));
        $data['lines'] = ['invalid' => $data['lines'][0]];
        $this->postJson('/shop/receipts', $data)->assertUnprocessable()->assertJsonValidationErrors('lines');
    }

    public function test_database_movement_foreign_key_rejects_a_different_tenant_product(): void
    {
        [$owner, $data] = $this->fixture();
        $receipt = $this->draft($owner, $data);
        $this->withinTenant($owner->tenant, fn () => app(InventoryService::class)->post($owner, $receipt->id, 1, (string) Str::uuid()));
        $other = User::factory()->owner()->create();
        $foreign = $this->withinTenant($other->tenant, fn () => Product::factory()->create());
        $movement = DB::table('stock_movements')->orderBy('id')->first();
        try {
            DB::table('stock_movements')->where('id', $movement->id)->update(['product_id' => $foreign->id]);
            $this->fail('Composite ownership constraint must reject the write');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('23000', $exception->getCode());
        }
        $this->assertSame((int) $movement->product_id, (int) DB::table('stock_movements')->where('id', $movement->id)->value('product_id'));
    }
}
