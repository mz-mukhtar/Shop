<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;

class InitializeLocalShop extends Command
{
    protected $signature = 'shop:init-local {--fresh : Initialize a new local environment} {--database= : Absolute path to a new empty SQLite file}';

    protected $description = 'Create a local environment and app key without modifying an existing environment or migrating a database';

    public function handle(): int
    {
        if (! $this->option('fresh') || ! app()->environment('local')) {
            $this->error('Run with APP_ENV=local and --fresh to initialize an isolated local environment.');

            return self::FAILURE;
        }

        $path = app()->environmentPath().'/.env';
        if (file_exists($path) || is_link($path)) {
            $this->info('Existing .env preserved. No key was generated.');

            return self::SUCCESS;
        }
        if (app()->configurationIsCached() || app()->environmentFile() !== '.env' || filled(config('app.key'))) {
            $this->error('Fresh initialization requires uncached configuration and no alternate environment file or externally supplied app key.');

            return self::FAILURE;
        }

        $selected = (string) $this->option('database');
        $database = str_starts_with($selected, DIRECTORY_SEPARATOR) ? realpath($selected) : false;
        if ($database === false || ! is_file($database) || ! is_writable($database)
            || filesize($database) !== 0 || strpbrk($database, "'\\\r\n") !== false) {
            $this->error('Select a writable, empty SQLite file by absolute path with --database.');

            return self::FAILURE;
        }

        $template = file_get_contents(base_path('.env.example'));
        if ($template === false) {
            $this->error('The local environment template could not be read.');

            return self::FAILURE;
        }
        $key = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        $content = str_replace(
            ["\nAPP_KEY=\n", "\nDB_CONNECTION=sqlite\n"],
            ["\nAPP_KEY=$key\n", "\nDB_CONNECTION=sqlite\nDB_DATABASE='$database'\n"],
            $template,
            $replacements,
        );
        if ($replacements !== 2) {
            $this->error('The environment template is missing its expected setup fields.');

            return self::FAILURE;
        }

        $temporary = tempnam(app()->environmentPath(), '.env.init-');
        if ($temporary === false) {
            $this->error('A private temporary environment file could not be created.');

            return self::FAILURE;
        }
        try {
            if (file_put_contents($temporary, $content) !== strlen($content)) {
                $this->error('The new environment file could not be written.');

                return self::FAILURE;
            }
            if (! @link($temporary, $path)) {
                if (file_exists($path) || is_link($path)) {
                    $this->info('An environment file already exists and was preserved.');

                    return self::SUCCESS;
                }
                $this->error('The new environment file could not be installed.');

                return self::FAILURE;
            }
        } finally {
            unlink($temporary);
        }

        $this->info('Created a private local .env with a new key. Database migrations are a separate step.');

        return self::SUCCESS;
    }
}
