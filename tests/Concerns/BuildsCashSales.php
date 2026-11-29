<?php

namespace Tests\Concerns;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Str;

trait BuildsCashSales
{
    protected function stock(User $owner, string $unit = 'pcs'): Product
    {
        return $this->withinTenant($owner->tenant, function () use ($owner, $unit) {
            $item = Product::factory()->create(['unit' => $unit, 'selling_price_minor' => 10000]);
            $supplier = Supplier::factory()->create();
            $inventory = app(InventoryService::class);
            foreach ([['2', '40'], ['3', '50']] as [$quantity,$cost]) {
                $draft = $inventory->draft($owner, ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-29', 'transport_total' => '0', 'labor_total' => '0',
                    'lines' => [['product_id' => $item->id, 'unit' => $unit, 'quantity' => $quantity, 'unit_purchase_cost' => $cost, 'stock_status' => 'saleable']]]);
                $inventory->post($owner, $draft->id, 1, (string) Str::uuid());
            }

            return $item;
        });
    }

    protected function loginAs(User $user): void
    {
        $this->actingAs($user)->withSession(['auth_version' => $user->session_version]);
    }

    protected function open(User $owner, User $cashier): int
    {
        $this->loginAs($owner);
        $till = $this->postJson('/shop/sales/drawer/till.create', ['operation_key' => (string) Str::uuid(), 'name' => 'Counter'])->assertOk()->json('id');
        $this->loginAs($cashier);

        return $this->postJson('/shop/sales/drawer/cash.open', ['operation_key' => (string) Str::uuid(), 'till' => $till, 'amount' => '100'])->assertOk()->json('id');
    }
}
