<?php

namespace Database\Factories;

use App\CustomerType;
use App\Models\Sale;
use App\Models\User;
use App\PaymentMethod;
use App\Support\TenantContext;
use App\TaxMode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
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
            'customer_id' => null,
            'user_id' => User::factory()->state(fn (): array => ['tenant_id' => app(TenantContext::class)->requireId()]),
            'reference_no' => 'INV-'.fake()->unique()->numberBetween(1000, 99999),
            'sold_at' => now(),
            'customer_type' => CustomerType::WalkIn->value,
            'subtotal' => 0,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total' => 0,
            'tax_mode' => TaxMode::None->value,
            'tax_rate' => 0,
            'tax_inclusive' => false,
            'payment_method' => PaymentMethod::Cash->value,
            'total_cogs' => 0,
            'gross_profit' => 0,
            'notes' => null,
        ];
    }

    public function walkIn(): static
    {
        return $this->state(fn (array $attributes): array => [
            'customer_id' => null,
            'customer_type' => CustomerType::WalkIn->value,
        ]);
    }
}
