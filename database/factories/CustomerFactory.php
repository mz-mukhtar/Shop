<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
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
            'name' => fake()->name(),
            'phone' => fake()->numerify('09########'),
            'credit_balance' => 0,
        ];
    }
}
