<?php

namespace App\Console\Commands;

use App\Services\FirstPlatformAdmin;
use DomainException;
use Illuminate\Console\Command;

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
        if (! FirstPlatformAdmin::valid(['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation])) {
            $this->error('Invalid account details or password confirmation.');

            return self::FAILURE;
        }

        try {
            FirstPlatformAdmin::create($email, $name, $password);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Platform identity created. Sign in and verify email before platform access.');

        return self::SUCCESS;
    }
}
