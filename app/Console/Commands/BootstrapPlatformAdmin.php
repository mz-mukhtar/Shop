<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class BootstrapPlatformAdmin extends Command
{
    protected $signature = 'platform:bootstrap-admin {email} {name} {--confirm-new-platform}';

    protected $description = 'Create the first explicitly granted platform account; never promotes or enables existing users';

    public function handle(): int
    {
        if (! $this->option('confirm-new-platform') || ! $this->input->isInteractive()) {
            $this->error('Requires an interactive trusted console and --confirm-new-platform.');

            return self::FAILURE;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        $name = (string) $this->argument('name');
        $password = $this->secret('New password (never printed)');
        $confirmation = $this->secret('Confirm new password');
        $validator = Validator::make(['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation], ['email' => ['required', 'email:filter', 'max:254'], 'name' => ['required', 'string', 'max:150'], 'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()]]);
        if ($validator->fails()) {
            $this->error('Invalid account details or password confirmation.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($email, $name, $password): int {
            DB::table('platform_controls')->where('key', 'bootstrap')->lockForUpdate()->firstOrFail();
            if (User::query()->where('is_platform_admin', true)->exists() || User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $this->error('Bootstrap is already complete or the identity already exists. No account changed.');

                return self::FAILURE;
            }
            $user = new User;
            $user->forceFill(['email' => $email, 'name' => $name, 'password' => $password, 'role' => 'super_admin', 'tenant_id' => null, 'is_platform_admin' => true, 'is_active' => true, 'email_verified_at' => null, 'is_otp_verified' => false, 'session_version' => 1])->save();
            DB::table('administration_events')->insert(['tenant_id' => null, 'actor_id' => $user->id, 'subject_user_id' => $user->id, 'event' => 'platform.bootstrapped', 'details' => '{}', 'created_at' => now()]);
            $this->info('Platform identity created. Sign in and verify email before platform access.');

            return self::SUCCESS;
        }, 3);
    }
}
