<?php

namespace Database\Factories;

use App\Models\InventoryBatchItem;
use App\Models\SaleBatchAllocation;
use App\Models\SaleLine;
use App\Support\TenantContext;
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
            'tenant_id' => fn (): int => app(TenantContext::class)->requireId(),
            'inventory_batch_item_id' => InventoryBatchItem::factory(),
            'sale_line_id' => fn (array $attributes): int => SaleLine::factory()->create([
                'product_id' => InventoryBatchItem::query()->findOrFail($attributes['inventory_batch_item_id'])->product_id,
                'is_custom_item' => false,
            ])->id,
            'qty_allocated' => 1,
            'unit_landed_cost' => 100,
            'unit_purchase_cost' => 100,
            'unit_transport_cost' => 0,
            'unit_labor_cost' => 0,
        ];
    }
}
