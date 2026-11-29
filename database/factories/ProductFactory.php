<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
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
            'category_id' => Category::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'barcode' => fake()->numerify('200#########'),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'unit' => 'pcs',
            'image_url' => null,
            'selling_price' => fake()->randomFloat(2, 20, 500),
            'low_stock_threshold' => 5,
            'parameters_json' => null,
            'is_published_publicly' => true,
        ];
    }

    public function lowStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'low_stock_threshold' => 5,
        ]);
    }

    public function unpublished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_published_publicly' => false,
        ]);
    }
}
