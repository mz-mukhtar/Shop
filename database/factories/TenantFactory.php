<?php

namespace Database\Factories;

use App\TaxMode;
use App\TenantStatus;
use App\Models\Tenant;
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
