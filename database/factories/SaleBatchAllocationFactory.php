<?php

namespace Database\Factories;

use App\Models\SaleLine;
use App\Models\Tenant;
use App\Models\SaleBatchAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleBatchAllocation>
 */
class SaleBatchAllocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sale_line_id' => SaleLine::factory(),
            'inventory_batch_item_id' => null,
            'qty_allocated' => 1,
            'unit_landed_cost' => 100,
            'unit_purchase_cost' => 100,
            'unit_transport_cost' => 0,
            'unit_labor_cost' => 0,
        ];
    }
}
