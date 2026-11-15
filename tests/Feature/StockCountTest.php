<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockCountTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function fixture(): array
    {
        $actor = User::factory()->owner()->create();
        [$supplier, $product] = $this->withinTenant($actor->tenant, fn () => [Supplier::factory()->create(), Product::factory()->create(['unit' => 'pcs'])]);
        $this->actingAs($actor)->withSession(['auth_version' => $actor->session_version]);

        return [$actor, $supplier, $product];
    }

    private function receive(User $actor, Supplier $supplier, Product $product): void
    {
        app(TenantContext::class)->runForUser($actor, function () use ($actor, $supplier, $product): void {
            $service = app(InventoryService::class);
            $receipt = $service->draft($actor, ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-15', 'transport_total' => '0', 'labor_total' => '0', 'lines' => [['product_id' => $product->id, 'unit' => 'pcs', 'quantity' => '2', 'unit_purchase_cost' => '10', 'stock_status' => 'saleable']]]);
            $service->post($actor, $receipt->id, 1, (string) Str::uuid());
        });
    }

    public function test_counts_capture_submit_and_review_without_posting_adjustments(): void
    {
        [$owner, $supplier, $product] = $this->fixture();
        $this->receive($owner, $supplier, $product);
        $this->post('/shop/stock-counts', ['products' => [$product->id], 'notes' => 'Shelf count'])->assertRedirect();
        $count = DB::table('stock_counts')->sole();
        $line = DB::table('stock_count_lines')->sole();
        $this->assertSame(2000, (int) $line->expected_milli);
        $this->get('/shop/stock-counts/'.$count->id)->assertInertia(fn (Assert $page) => $page->component('Shop/Inventory/CountShow')->where('count.lines.0.expected', '2'));
        $this->post('/shop/stock-counts/'.$count->id.'/submit', ['lock_version' => 1, 'lines' => [['id' => $line->id, 'actual' => '3']]])->assertRedirect();
        $this->post('/shop/stock-counts/'.$count->id.'/review', ['lock_version' => 2])->assertRedirect();
        $this->assertDatabaseHas('stock_counts', ['id' => $count->id, 'status' => 'reviewed', 'reviewer_id' => $owner->id]);
        $this->assertSame(2000, (int) DB::table('inventory_batch_items')->value('qty_remaining_milli'));
        $this->assertDatabaseCount('stock_movements', 1);
        $this->post('/shop/stock-counts/'.$count->id.'/post')->assertNotFound();
    }

    public function test_receiving_after_snapshot_marks_submission_stale(): void
    {
        [$owner, $supplier, $product] = $this->fixture();
        $this->post('/shop/stock-counts', ['products' => [$product->id]])->assertRedirect();
        $count = DB::table('stock_counts')->sole();
        $line = DB::table('stock_count_lines')->sole();
        $this->receive($owner, $supplier, $product);
        $this->post('/shop/stock-counts/'.$count->id.'/submit', ['lock_version' => 1, 'lines' => [['id' => $line->id, 'actual' => '0']]])->assertRedirect();
        $this->assertDatabaseHas('stock_counts', ['id' => $count->id, 'status' => 'stale']);
        $this->postJson('/shop/stock-counts/'.$count->id.'/review', ['lock_version' => 2])->assertConflict();
    }

    public function test_cross_tenant_and_cashier_count_access_is_denied(): void
    {
        [$owner, $supplier, $product] = $this->fixture();
        $foreign = User::factory()->owner()->create();
        $other = $this->withinTenant($foreign->tenant, fn () => Product::factory()->create());
        $this->postJson('/shop/stock-counts', ['products' => [$other->id]])->assertUnprocessable();
        $this->post('/shop/stock-counts', ['products' => [$product->id]])->assertRedirect();
        $id = DB::table('stock_counts')->value('id');
        $this->actingAs($foreign)->withSession(['auth_version' => $foreign->session_version])->get('/shop/stock-counts/'.$id)->assertNotFound();
        $cashier = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'cashier']);
        $this->actingAs($cashier)->withSession(['auth_version' => $cashier->session_version])->get('/shop/stock-counts')->assertForbidden();
    }
}
