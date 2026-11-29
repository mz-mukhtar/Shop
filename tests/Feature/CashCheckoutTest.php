<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class CashCheckoutTest extends TestCase
{
    use BuildsCashSales;
    use LazilyRefreshDatabase;

    public function test_multibatch_sale_replay_cash_close_and_privacy(): void
    {
        $owner = User::factory()->owner()->create();
        $cashier = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'cashier']);
        $product = $this->stock($owner);
        $session = $this->open($owner, $cashier);
        $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '3', 'unit' => 'pcs']]];
        $quote = $this->postJson('/shop/sales/quote', $cart)->assertOk()->assertJsonPath('total', '300.00')->assertDontSee('cost4')->json('token');
        $post = $cart + ['token' => $quote, 'operation_key' => (string) Str::uuid(), 'tender' => '350'];
        $this->postJson('/shop/sales/checkout', array_replace($post, ['tender' => '250']))->assertUnprocessable();
        $id = $this->postJson('/shop/sales/checkout', $post)->assertOk()->json('id');
        $this->postJson('/shop/sales/checkout', $post)->assertOk()->assertJsonPath('replay', true);
        $this->postJson('/shop/sales/checkout', array_replace($post, ['tender' => '351']))->assertConflict();
        $this->get('/shop/sales/'.$id)->assertOk()->assertDontSee('total_cogs_minor')->assertDontSee('purchase_cost4');
        $this->assertDatabaseHas('sales', ['total_minor' => 30000, 'total_cogs_minor' => 13000, 'gross_profit_minor' => 17000]);
        $this->assertDatabaseHas('cash_payments', ['change_minor' => 5000, 'retained_minor' => 30000]);
        $this->assertDatabaseCount('sale_batch_allocations', 2);
        $this->get('/shop')->assertInertia(fn ($page) => $page->component('Shop/Shift')->where('open', true)
            ->where('retained', 30000)->has('receipts', 1)->where('receipts.0.id', $id)->missing('receipts.0.total_cogs_minor'));
        $this->assertSame(2000, (int) DB::table('inventory_batch_items')->sum('qty_remaining_milli'));
        $this->assertSame(1000000, (int) DB::table('inventory_batch_items')->sum('purchase_remaining_cost4'));
        $close = ['session' => $session, 'amount' => '399', 'operation_key' => (string) Str::uuid()];
        $this->postJson('/shop/sales/drawer/cash.close', $close)->assertOk();
        $this->assertDatabaseHas('cash_sessions', ['expected_minor' => 40000, 'variance_minor' => -100]);
        $this->postJson('/shop/sales/quote', $cart)->assertUnprocessable();
        $other = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'cashier']);
        $this->loginAs($other);
        $this->get('/shop')->assertInertia(fn ($page) => $page->where('open', false)->where('retained', null)->has('receipts', 0));
        $this->getJson('/shop/sales/drawer/'.$session)->assertForbidden();
        $this->getJson('/shop/sales/'.$id)->assertForbidden();
        $this->postJson('/shop/sales/drawer/cash.close', $close)->assertForbidden();
        $this->loginAs(User::factory()->owner()->create());
        $this->getJson('/shop/sales/'.$id)->assertNotFound();
    }

    public function test_reprice_and_payment_failure_leave_fractional_stock_intact(): void
    {
        $owner = User::factory()->owner()->create();
        $product = $this->stock($owner, 'kg');
        $session = $this->open($owner, $owner);
        $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '4.125', 'unit' => 'kg']]];
        $token = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
        $post = $cart + ['token' => $token, 'operation_key' => (string) Str::uuid(), 'tender' => '500'];
        DB::table('products')->where('id', $product->id)->update(['selling_price_minor' => 10100]);
        $this->postJson('/shop/sales/checkout', $post)->assertConflict();
        $post['token'] = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
        DB::beforeExecuting(function ($sql): void {
            if (str_starts_with(strtolower($sql), 'insert into') && str_contains($sql, 'cash_payments')) {
                throw new \RuntimeException('Synthetic payment failure');
            }
        });
        $this->postJson('/shop/sales/checkout', $post)->assertStatus(500);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame(5000, (int) DB::table('inventory_batch_items')->sum('qty_remaining_milli'));
        $this->assertDatabaseMissing('tenant_operations', ['kind' => 'sale.post']);
    }
}
