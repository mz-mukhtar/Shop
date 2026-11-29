<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Support\PlanEligibility;
use App\TaxMode;
use App\TenantStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'plan_id' => SubscriptionPlan::factory()->state(['max_users' => 10, 'max_products' => 100, 'features_json' => array_fill_keys(PlanEligibility::FEATURES, true)]),
            'assignment_starts_at' => now()->subMinute(),
            'assignment_ends_at' => null,
            'plan_snapshot_json' => ['schema_version' => 1, 'max_users' => 10, 'max_products' => 100, 'features' => array_fill_keys(PlanEligibility::FEATURES, true)],
            'slug' => fake()->unique()->slug(2),
            'logo' => null,
            'banner' => null,
            'description' => fake()->sentence(),
            'category' => fake()->randomElement(['Hardware', 'Machinery', 'Retail', 'Grocery']),
            'phone' => fake()->numerify('09########'),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'working_hours' => ['Mon-Fri' => '8:30-18:00', 'Sat' => '9:00-13:00'],
            'is_public_in_directory' => true,
            'status' => TenantStatus::Active->value,
            'tax_mode' => TaxMode::None->value,
            'tax_rate' => 0,
            'tax_inclusive' => false,
            'default_target_markup' => 15,
            'default_transport_cost' => 0,
            'default_labor_cost' => 0,
            'parameter_schema_json' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TenantStatus::Active->value,
            'is_public_in_directory' => true,
        ]);
    }

    public function vat15(): static
    {
        return $this->state(fn (array $attributes): array => [
            'tax_mode' => TaxMode::Vat15->value,
        ]);
    }
}
