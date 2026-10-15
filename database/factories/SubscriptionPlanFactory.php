<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Basic', 'Standard', 'Business']) . fake()->unique()->numberBetween(1, 999),
            'slug' => fake()->unique()->slug(1) . '-plan',
            'tagline' => fake()->sentence(),
            'price_monthly' => fake()->randomElement([0, 250, 500, 900]),
            'max_users' => fake()->randomElement([2, 5, 10]),
            'max_products' => fake()->randomElement([50, 200, 1000]),
            'features_json' => ['pos' => true, 'reports' => true],
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
