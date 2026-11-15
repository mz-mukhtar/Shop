<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'tenant_id' => Tenant::factory(),
            'username' => fake()->unique()->userName(),
            'phone' => fake()->numerify('09########'),
            'is_otp_verified' => true,
            'role' => UserRole::Cashier->value,
            'permissions_json' => null,
            'is_active' => true,
            'session_version' => 1,
            'last_login_at' => null,
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'tenant_id' => null,
            'role' => UserRole::SuperAdmin->value,
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => UserRole::Owner->value,
        ]);
    }

    public function otpVerified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_otp_verified' => true,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
            'is_otp_verified' => false,
        ]);
    }
}
