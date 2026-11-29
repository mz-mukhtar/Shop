<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class OwnerReportsTest extends TestCase
{
    use BuildsCashSales,LazilyRefreshDatabase;

    private function op(string $path, array $payload): TestResponse
    {
        return $this->postJson('/shop/'.$path, $payload + ['operation_key' => (string) Str::uuid()]);
    }

    public function test_named_customer_cash_return_expense_and_addis_midnight_periods_reconcile(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-29 20:59:59', 'UTC'));
        $owner = User::factory()->owner()->create();
        $product = $this->stock($owner);
        $session = $this->open($owner, $owner);
        $customer = $this->op('customers', ['name' => '=Synthetic contact', 'phone' => '+251000000000'])->assertOk()->json('id');
        $cart = ['customer_id' => $customer, 'session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '3', 'unit' => 'pcs']]];
        $quote = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
        $sale = $this->op('sales/checkout', $cart + ['token' => $quote, 'tender' => '350'])->assertOk()->json('id');
        $this->assertDatabaseHas('sales', ['id' => $sale, 'customer_id' => $customer]);
        $this->op('settings/returns', ['mode' => 'one', 'staff' => []])->assertOk();
        $expense = $this->op('expenses', ['title' => 'Packing supplies', 'amount' => '15.25', 'date' => '2026-11-29', 'reason' => 'Paper bags'])->assertOk()->json('id');
        $this->travel(1)->seconds();
        $id = $this->op('returns/request/'.$sale, ['items' => [['line' => DB::table('sale_lines')->value('id'), 'quantity' => '1', 'disposition' => 'resellable']], 'reason' => 'Return', 'evidence' => 'Inspected', 'session' => $session])->assertOk()->json('id');
        $this->op('returns/approve/'.$id, ['version' => 1])->assertOk();
        $this->op('returns/post/'.$id, ['version' => 1])->assertOk();
        $reverse = ['reason' => 'Duplicate expense', 'operation_key' => (string) Str::uuid()];
        $this->op('expenses/'.$expense, $reverse)->assertOk();
        $this->op('expenses/'.$expense, $reverse)->assertOk()->assertJsonPath('replay', true);
        $this->op('expenses/'.$expense, ['reason' => 'Again'])->assertConflict();
        $this->op('sales/drawer/cash.close', ['session' => $session, 'amount' => '300'])->assertOk();
        $this->get('/shop/reports?from=2026-11-29&to=2026-11-30')->assertOk()->assertInertia(fn (Assert $p) => $p->where('totals.net_sales', 20000)->where('totals.net_cogs', 8000)->where('totals.gross_profit', 12000)->where('totals.after_expenses', 12000)->where('totals.expenses', 0)->where('totals.cash_after_refunds', 20000)->where('totals.variance', 0)->where('totals.bridge_cost4', 0)->has('records.data', 5));
        $this->get('/shop/reports')->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-11-30')->where('totals.refunds', 10000)->where('totals.gross', 0)->where('totals.expenses', -1525));
        $this->get('/shop/reports?from=2026-11-29')->assertInertia(fn (Assert $p) => $p->where('totals.gross', 30000)->where('totals.refunds', 0)->where('totals.expenses', 1525));
        $csv = $this->get('/shop/reports/export?from=2026-11-29&to=2026-11-30')->assertOk()->streamedContent();
        $this->assertStringContainsString('gross_profit,120.00,ETB', $csv);
        $this->assertStringContainsString("'=Synthetic contact", $this->get('/shop/customers/export')->assertOk()->streamedContent());
        $this->get('/shop/sales/drawer/'.$session)->assertInertia(fn (Assert $p) => $p->where('expected', 30000)->where('variance', 0)->has('entries.data', 3));
        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_customer_tenant_scope_edit_versions_exports_and_report_cost_denials(): void
    {
        $owner = User::factory()->owner()->create();
        $other = User::factory()->owner()->create();
        $this->loginAs($other);
        $foreign = $this->op('customers', ['name' => 'Private other shop'])->assertOk()->json('id');
        $session = $this->open($owner, $owner);
        $product = $this->stock($owner);
        $this->postJson('/shop/sales/quote', ['customer_id' => $foreign, 'session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit' => 'pcs']]])->assertNotFound();
        $this->op('customers/'.$foreign, ['name' => 'Edit', 'version' => 1])->assertNotFound();
        $this->get('/shop/customers/lookup?q=Private')->assertJsonCount(0, 'items');
        $id = $this->op('customers', ['name' => 'Ada'])->assertOk()->json('id');
        $this->op('customers/'.$id, ['name' => 'Ada T', 'version' => 1])->assertOk();
        $this->op('customers/'.$id, ['name' => 'Old', 'version' => 1])->assertConflict();
        $manager = User::factory()->create(['role' => 'manager', 'tenant_id' => $owner->tenant_id, 'permissions_json' => ['schema_version' => 1, 'denied' => ['costs.view']]]);
        $this->loginAs($manager);
        $this->get('/shop/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->missing('totals.net_cogs')->missing('totals.gross_profit')->missing('totals.expenses')->missing('units.0.value_cost4'));
        $csv = $this->get('/shop/reports/export')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('gross_profit', $csv);
        $this->get('/shop/customers/export')->assertForbidden();
        $cashier = User::factory()->create(['role' => 'cashier', 'tenant_id' => $owner->tenant_id]);
        $this->loginAs($cashier);
        $this->get('/shop/reports')->assertForbidden();
        $this->get('/shop/expenses')->assertForbidden();
    }
}
