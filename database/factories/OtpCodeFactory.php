<?php

namespace Database\Factories;

use App\OtpPurpose;
use App\Models\User;
use App\Models\OtpCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OtpCode>
 */
class OtpCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'target_email_or_phone' => fake()->safeEmail(),
            'code' => fake()->numerify('######'),
            'purpose' => OtpPurpose::VerifyEmail->value,
            'expires_at' => now()->addMinutes(10),
            'verified_at' => null,
            'attempts' => 0,
        ];
    }

    public function purpose(OtpPurpose $purpose): static
    {
        return $this->state(fn (array $attributes): array => [
            'purpose' => $purpose->value,
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'verified_at' => now(),
        ]);
    }
}
