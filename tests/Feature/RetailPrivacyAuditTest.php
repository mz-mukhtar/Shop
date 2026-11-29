<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class RetailPrivacyAuditTest extends TestCase
{
    use BuildsCashSales, LazilyRefreshDatabase;

    public function test_another_owner_only_sees_their_own_retail_records_and_exports(): void
    {
        $owner = User::factory()->owner()->create();
        $otherOwner = User::factory()->owner()->create();
        $product = $this->stock($owner);
        $session = $this->open($owner, $owner);
        $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'quantity' => '1', 'unit' => 'pcs']]];
        $quote = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
        $sale = $this->postJson('/shop/sales/checkout', $cart + ['token' => $quote, 'operation_key' => (string) Str::uuid(), 'tender' => '100'])->assertOk()->json('id');
        $return = $this->postJson('/shop/returns/request/'.$sale, ['operation_key' => (string) Str::uuid(), 'session' => $session, 'reason' => 'Damaged package', 'evidence' => 'Inspected at counter', 'items' => [['line' => DB::table('sale_lines')->sole()->id, 'quantity' => '1', 'disposition' => 'nonresellable']]])->assertOk()->json('id');
        $expense = $this->postJson('/shop/expenses', ['operation_key' => (string) Str::uuid(), 'title' => 'Private first shop expense', 'reason' => 'Packaging', 'amount' => '5', 'date' => now('Africa/Addis_Ababa')->toDateString()])->assertOk()->json('id');
        $this->postJson('/shop/customers', ['operation_key' => (string) Str::uuid(), 'name' => 'First shop customer'])->assertOk();

        $this->loginAs($otherOwner);

        $this->get('/shop/sales/'.$sale)->assertNotFound();
        $this->get('/shop/sales/drawer/'.$session)->assertNotFound();
        $this->get('/shop/returns?return='.$return)->assertNotFound();
        $this->get('/shop/expenses?id='.$expense)->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->postJson('/shop/expenses/'.$expense, ['operation_key' => (string) Str::uuid(), 'reason' => 'Wrong record'])->assertNotFound();
        $this->get('/shop/reports')->assertInertia(fn (Assert $page) => $page->where('totals.gross', 0)->has('records.data', 0));
        $this->assertStringNotContainsString('Private first shop expense', $this->get('/shop/reports/export')->assertOk()->streamedContent());
        $this->assertStringNotContainsString('First shop customer', $this->get('/shop/customers/export')->assertOk()->streamedContent());
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('cash_payments', 1);
    }
}
