<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Models\SaleLine;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleLine>
 */
class SaleLineFactory extends Factory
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
            'sale_id' => Sale::factory(),
            'product_id' => null,
            'description' => fake()->words(3, true),
            'qty' => 1,
            'unit_price' => 100,
            'unit_cost' => 80,
            'line_total' => 100,
            'line_tax' => 0,
            'line_cogs' => 80,
            'line_profit' => 20,
            'is_custom_item' => true,
            'parameters_json' => null,
        ];
    }

    public function customItem(): static
    {
        return $this->state(fn (array $attributes): array => [
            'product_id' => null,
            'is_custom_item' => true,
        ]);
    }
}
