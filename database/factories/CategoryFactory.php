<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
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
            'name' => fake()->randomElement(['Pumps', 'Pipes', 'Fittings', 'Tools', 'Fasteners']),
            'slug' => fake()->unique()->slug(2),
            'description' => fake()->sentence(),
        ];
    }
}
