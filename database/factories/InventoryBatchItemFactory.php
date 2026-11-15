<?php

namespace Database\Factories;

use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Support\TenantContext;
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

        return [
            'tenant_id' => fn (): int => app(TenantContext::class)->requireId(),
            'batch_id' => InventoryBatch::factory(),
            'product_id' => Product::factory(),
            'qty_received' => 20,
            'qty_remaining' => 20,
            'unit_purchase_cost' => '100.0000',
            'unit_transport_cost' => '2.0000',
            'unit_labor_cost' => '1.0000',
            'landed_unit_cost' => '103.0000',
            'suggested_selling_price' => 0,
        ];
    }
}
