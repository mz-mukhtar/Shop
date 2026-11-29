<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class FirstPlatformAdmin
{
    public static function valid(array $input): bool
    {
        return Validator::make($input, [
            'email' => ['required', 'email:filter', 'max:254'],
            'name' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ])->passes();
    }

    public static function create(string $email, string $name, string $password): User
    {
        return DB::transaction(function () use ($email, $name, $password): User {
            DB::table('platform_controls')->where('key', 'bootstrap')->lockForUpdate()->firstOrFail();
            $email = strtolower(trim($email));
            if (User::query()->where('is_platform_admin', true)->exists() || User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw new DomainException('Bootstrap is already complete or the identity already exists. No account changed.');
            }
            $user = new User;
            $user->forceFill(['email' => $email, 'name' => $name, 'password' => $password, 'role' => 'super_admin', 'tenant_id' => null, 'is_platform_admin' => true, 'is_active' => true, 'email_verified_at' => null, 'is_otp_verified' => false, 'session_version' => 1])->save();
            DB::table('administration_events')->insert(['tenant_id' => null, 'actor_id' => $user->id, 'subject_user_id' => $user->id, 'event' => 'platform.bootstrapped', 'details' => '{}', 'created_at' => now()]);

            return $user;
        }, 3);
    }
}
