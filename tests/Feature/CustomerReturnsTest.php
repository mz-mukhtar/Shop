<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class CustomerReturnsTest extends TestCase
{
    use BuildsCashSales, LazilyRefreshDatabase;

    private function transact(string $path, array $data = []): TestResponse
    {
        return $this->postJson('/shop/'.$path, $data + ['operation_key' => (string) Str::uuid()]);
    }

    private function example(string $unit = 'pcs', bool $free = false): array
    {
        $owner = User::factory()->owner()->create();
        $product = $this->stock($owner, $unit);
        $session = $this->open($owner, $owner);
        $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '3', 'unit' => $unit] + ($free ? ['override' => '0', 'reason' => 'Approved gift', 'below_cost' => true] : [])]];
        $token = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
        $sale = $this->transact('sales/checkout', $cart + ['token' => $token, 'tender' => '350'])->assertOk()->json('id');
        $data = ['reason' => 'Returned at counter', 'evidence' => 'Inspected sealed product', 'session' => $session, 'items' => [['line' => DB::table('sale_lines')->value('id'), 'quantity' => '1', 'disposition' => 'resellable']]];

        return [$owner, $sale, $data];
    }

    public function test_delegated_shopkeeper_posts_one_refund_and_restores_original_cost(): void
    {
        [$owner,$sale,$data] = $this->example();
        $staff = User::factory()->create(['role' => 'storekeeper', 'tenant_id' => $owner->tenant_id]);
        $this->transact('settings/returns', ['mode' => 'one', 'staff' => [$staff->id]])->assertOk();
        $this->loginAs($staff);
        $this->get('/shop/returns?reference='.DB::table('sales')->value('reference_no'))->assertOk();
        $this->getJson('/shop/sales/'.$sale)->assertForbidden();
        $this->transact('settings/returns', ['mode' => 'one', 'staff' => []])->assertForbidden();
        $id = $this->transact('returns/request/'.$sale, $data)->assertOk()->json('id');
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertOk();
        $this->loginAs($owner);
        $this->transact('settings/returns', ['mode' => 'two', 'staff' => []])->assertOk();
        $this->loginAs($staff);
        $this->transact('returns/post/'.$id, ['version' => 1])->assertForbidden();
        $this->loginAs($owner);
        $this->transact('settings/returns', ['mode' => 'two', 'staff' => [$staff->id]])->assertOk();
        $this->loginAs($staff);
        $key = ['version' => 1, 'operation_key' => (string) Str::uuid()];
        $this->transact('returns/post/'.$id, $key)->assertOk();
        $this->transact('returns/post/'.$id, $key)->assertOk()->assertJsonPath('replay', true);
        $this->transact('returns/post/'.$id, ['version' => 1])->assertConflict();
        $this->assertDatabaseHas('customer_returns', ['mode' => 'one', 'requester_id' => $staff->id, 'approver_id' => $staff->id, 'poster_id' => $staff->id, 'refund_minor' => 10000, 'reversed_cogs_minor' => 5000]);
        $this->assertDatabaseHas('return_settings_events', ['actor_id' => $owner->id]);
        $this->assertSame(30000, (int) DB::table('cash_entries')->sum('amount_minor'));
        $this->assertSame(3000, (int) DB::table('inventory_batch_items')->sum('qty_remaining_milli'));
        $this->assertSame(1500000, (int) DB::table('inventory_batch_items')->sum('purchase_remaining_cost4'));
        $this->assertSame(1, DB::table('cash_entries')->where('kind', 'refund')->count());
        $this->loginAs($owner);
        $this->transact('sales/drawer/cash.close', ['session' => $data['session'], 'amount' => '300'])->assertOk();
        $this->assertDatabaseHas('cash_sessions', ['expected_minor' => 30000, 'variance_minor' => 0]);
    }

    public function test_two_person_approval_binds_items_and_requires_current_funding(): void
    {
        [$owner,$sale,$data] = $this->example('kg');
        $manager = User::factory()->create(['role' => 'manager', 'tenant_id' => $owner->tenant_id]);
        $id = $this->transact('returns/request/'.$sale, $data)->assertOk()->json('id');
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertForbidden();
        $this->loginAs($manager);
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertOk();
        $this->loginAs($owner);
        $data['items'][0]['quantity'] = '0.125';
        $data['items'][0]['disposition'] = 'nonresellable';
        $this->transact('returns/edit/'.$id, $data + ['version' => 1])->assertOk();
        $this->loginAs($manager);
        $this->transact('returns/post/'.$id, ['version' => 1])->assertForbidden();
        $this->transact('returns/approve/'.$id, ['version' => 2])->assertOk();
        $this->loginAs($owner);
        $this->transact('sales/drawer/cash.out', ['session' => $data['session'], 'amount' => '400', 'reason' => 'Bank'])->assertOk();
        $this->loginAs($manager);
        $this->transact('returns/post/'.$id, ['version' => 2])->assertConflict();
        $this->assertDatabaseCount('return_allocations', 0);
        $this->loginAs($owner);
        $this->transact('sales/drawer/cash.in', ['session' => $data['session'], 'amount' => '12.50', 'reason' => 'Fund refund'])->assertOk();
        $this->loginAs($manager);
        $this->transact('returns/post/'.$id, ['version' => 2])->assertOk();
        $this->assertDatabaseHas('customer_returns', ['refund_minor' => 1250, 'reversed_cogs_minor' => 0, 'poster_id' => $manager->id]);
        $this->assertDatabaseHas('return_allocations', ['quantity_milli' => 125, 'destination_id' => null, 'posted_cogs_minor' => 625]);
        $this->assertDatabaseCount('stock_movements', 4);
        $data['items'][0]['quantity'] = '3';
        $this->transact('returns/request/'.$sale, $data)->assertConflict();
        $this->loginAs(User::factory()->owner()->create());
        $this->transact('returns/request/'.$sale, $data)->assertNotFound();
    }

    public function test_owner_approves_manager_request_and_original_charge_survives_repricing(): void
    {
        [$owner,$sale,$data] = $this->example('kg');
        $manager = User::factory()->create(['role' => 'manager', 'tenant_id' => $owner->tenant_id]);
        $this->loginAs($manager);
        $data['items'][0]['quantity'] = '0.375';
        $id = $this->transact('returns/request/'.$sale, $data)->assertOk()->json('id');
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertForbidden();
        DB::table('products')->where('tenant_id', $owner->tenant_id)->update(['selling_price_minor' => 20000]);
        $this->loginAs($owner);
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertOk();
        $this->transact('returns/post/'.$id, ['version' => 1])->assertOk();
        $this->assertDatabaseHas('customer_returns', ['requester_id' => $manager->id, 'approver_id' => $owner->id, 'refund_minor' => 3750, 'reversed_cogs_minor' => 1875]);
    }

    public function test_prior_sale_refund_after_expiry_checks_suspension_and_enabled_grants(): void
    {
        [$owner,$sale,$data] = $this->example();
        $staff = User::factory()->create(['role' => 'storekeeper', 'tenant_id' => $owner->tenant_id]);
        $this->transact('settings/returns', ['mode' => 'one', 'staff' => []])->assertOk();
        $this->loginAs($staff);
        $this->transact('returns/request/'.$sale, $data)->assertForbidden();
        $this->loginAs($owner);
        $this->transact('settings/returns', ['mode' => 'one', 'staff' => [$staff->id]])->assertOk();
        $this->loginAs($staff);
        $id = $this->transact('returns/request/'.$sale, $data)->assertOk()->json('id');
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertOk();
        $this->travel(2)->minutes();
        DB::table('tenants')->where('id', $owner->tenant_id)->update(['assignment_ends_at' => now()->subMinute(), 'status' => 'suspended']);
        $this->transact('returns/post/'.$id, ['version' => 1])->assertForbidden();
        DB::table('tenants')->where('id', $owner->tenant_id)->update(['status' => 'active']);
        $this->transact('returns/post/'.$id, ['version' => 1])->assertOk();
        $this->loginAs($owner);
        $this->transact('sales/drawer/cash.in', ['amount' => '1', 'session' => $data['session'], 'reason' => 'New payment'])->assertForbidden();
    }

    public function test_owner_only_zero_money_full_mixed_inspected_return_needs_no_drawer(): void
    {
        [$owner,$sale,$data] = $this->example('pcs', true);
        $this->transact('settings/returns', ['mode' => 'one', 'staff' => []])->assertOk();
        $this->transact('sales/drawer/cash.close', ['session' => $data['session'], 'amount' => '100'])->assertOk();
        $data['session'] = null;
        $data['items'][0]['disposition'] = 'pending';
        $id = $this->transact('returns/request/'.$sale, $data)->assertOk()->json('id');
        $this->transact('returns/approve/'.$id, ['version' => 1])->assertConflict();
        $data['items'][0]['disposition'] = 'nonresellable';
        $data['items'][] = array_replace($data['items'][0], ['quantity' => '2', 'disposition' => 'resellable', 'destination' => 'linked']);
        $this->transact('returns/edit/'.$id, $data + ['version' => 1])->assertUnprocessable();
        $data['items'][0]['allocation'] = DB::table('sale_batch_allocations')->where('sequence', 2)->value('id');
        $data['items'][1]['allocation'] = DB::table('sale_batch_allocations')->where('sequence', 1)->value('id');
        $this->transact('returns/edit/'.$id, $data + ['version' => 1])->assertOk();
        $this->transact('returns/approve/'.$id, ['version' => 2])->assertOk();
        $this->transact('returns/post/'.$id, ['version' => 2])->assertOk();
        $this->assertDatabaseHas('customer_returns', ['refund_minor' => 0, 'cash_entry_id' => null, 'reversed_cogs_minor' => 8000, 'approver_id' => $owner->id]);
        $this->assertDatabaseHas('inventory_batches', ['source_kind' => 'inspected_return']);
        $this->assertSame(0, DB::table('cash_entries')->where('kind', 'refund')->count());
    }
}
