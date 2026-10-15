<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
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
            'category' => fake()->randomElement(['Rent', 'Utilities', 'Transport', 'Salary']),
            'title' => fake()->sentence(3),
            'amount' => fake()->randomFloat(2, 100, 5000),
            'expense_date' => fake()->dateTimeBetween('-2 months', 'now'),
            'notes' => null,
        ];
    }
}
