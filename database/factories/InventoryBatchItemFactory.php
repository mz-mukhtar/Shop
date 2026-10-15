<?php

namespace Database\Factories;

use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\InventoryBatchItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryBatchItem>
 */
class InventoryBatchItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $purchase = fake()->randomFloat(4, 50, 900);
        $transport = round(fake()->randomFloat(4, 1, 40), 4);
        $labor = round(fake()->randomFloat(4, 0, 20), 4);

        return [
            'tenant_id' => Tenant::factory(),
            'batch_id' => InventoryBatch::factory(),
            'product_id' => Product::factory(),
            'qty_received' => 20,
            'qty_remaining' => 20,
            'unit_purchase_cost' => $purchase,
            'unit_transport_cost' => $transport,
            'unit_labor_cost' => $labor,
            'landed_unit_cost' => $purchase + $transport + $labor,
            'suggested_selling_price' => 0,
        ];
    }
}
