<?php

namespace Database\Factories;

use App\Models\OtpCode;
use App\Models\User;
use App\OtpPurpose;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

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
            'user_id' => User::factory()->unverified(),
            'target_email_or_phone' => fn (array $attributes): string => strtolower(User::query()->findOrFail($attributes['user_id'])->email),
            'code' => Hash::make('012345'),
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'invalidated_at' => null,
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
