<?php

namespace Database\Factories;

use App\Models\InventoryBatch;
use App\Models\Supplier;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryBatch>
 */
class InventoryBatchFactory extends Factory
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
            'supplier_id' => Supplier::factory(),
            'batch_code' => 'BATCH-'.fake()->unique()->numberBetween(1000, 99999),
            'received_date' => fake()->dateTimeBetween('-3 months', 'now'),
            'reference_no' => fake()->bothify('REF-####'),
            'transport_total' => 0,
            'labor_total' => 0,
            'target_markup_percent' => 15,
            'notes' => null,
        ];
    }
}
