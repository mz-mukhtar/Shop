<?php

namespace App\Services;

use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class BrowserInstallation
{
    private string $private;

    private string $journal;

    private array $state = [];

    private array $checks = [];

    private string $binary = '';

    private string $release;

    private array $manifest;

    private string $owner;

    public function __construct(private string $root, private string $public)
    {
        $this->private = $root.'/storage/app';
        $this->journal = $this->private.'/setup-progress.json';
        $this->manifest = json_decode(file_get_contents($root.'/RELEASE.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->release = $this->manifest['source_commit'];
    }

    public function handle(): void
    {
        foreach (['storage/app', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $path) {
            $this->checks[$path.' is writable'] = is_dir($this->root.'/'.$path) && is_writable($this->root.'/'.$path);
        }
        $this->checks['Private application can save protected configuration'] = is_writable($this->root);
        $this->checks['64-bit PHP '.PHP_VERSION.' and required extensions'] = true;
        $this->checks['Public root and compiled assets match this release'] = $this->assetsMatch();
        $this->checks['ImageMagick can read JPEG, PNG and WebP and write PNG'] = $this->checkMedia();
        $secretFile = $this->private.'/setup-secret';
        $secret = is_file($secretFile) && ! is_link($secretFile) && (fileperms($secretFile) & 0077) === 0 ? trim(file_get_contents($secretFile)) : '';
        $this->checks['Private setup-secret file (0600, at least 32 characters)'] = strlen($secret) >= 32;
        $error = null;
        $stage = 'gate';
        $nonce = base64_encode(random_bytes(18));
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-".$nonce."'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        if (! in_array(false, $this->checks, true)) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            session_name('__Host-shop_setup');
            session_save_path($this->root.'/storage/framework/sessions');
            session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Strict', 'path' => '/']);
            if (! session_start()) {
                throw new RuntimeException;
            }
            $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
            $this->owner = hash_hmac('sha256', $_SERVER['REMOTE_USER'], $secret);
            $lock = fopen($this->private.'/setup.lock', 'c');
            if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                http_response_code(409);
                echo 'Setup is running in another request. Reopen this page when it finishes.';

                return;
            }
            if (file_exists($this->root.'/.env')) {
                http_response_code(404);

                return;
            }
            $authenticated = hash_equals($this->owner, $_SESSION['operator'] ?? '');
            try {
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    if (! hash_equals($_SESSION['csrf'], $this->value('csrf'))) {
                        throw new InstallationProblem('Your form expired. Reload setup and try again.');
                    }
                    if (! $authenticated) {
                        if (! hash_equals($secret, $this->value('secret'))) {
                            throw new InstallationProblem('Check the one-time secret in the private application.');
                        }
                        session_regenerate_id(true);
                        $_SESSION['operator'] = $this->owner;
                        $_SESSION['csrf'] = bin2hex(random_bytes(32));
                        $this->load();
                    } else {
                        $this->load();
                        if ($this->value('revision') !== (string) $this->state['revision']) {
                            throw new InstallationProblem('Setup already progressed. Continue from the current step.');
                        }
                        $this->advance();
                    }
                    if ($this->state['step'] === 'complete') {
                        $stage = 'complete';
                        $_SESSION = [];
                        session_destroy();
                        setcookie('__Host-shop_setup', '', ['expires' => 1, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict', 'path' => '/']);
                    } else {
                        header('Location: /setup', true, 303);

                        return;
                    }
                } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    http_response_code(405);

                    return;
                } elseif ($authenticated) {
                    $this->load();
                }
            } catch (InstallationProblem $exception) {
                $error = $exception->getMessage();
                http_response_code(422);
            } catch (Throwable $exception) {
                error_log('Shop installer '.$this->stateStep().' failed: '.$exception::class);
                $error = match ($this->stateStep()) {
                    'database' => 'Connection failed. Check the cPanel database name, assigned user, privileges, host and password.',
                    'mail', 'inbox' => 'SMTP did not accept the message. Check encryption, port, sender, credentials and outbound access, then retry.',
                    default => 'Setup stopped. Preserve the database and private files. Reopen setup to check recorded progress.',
                };
                http_response_code(503);
            }
            if ($authenticated && $stage !== 'complete') {
                $stage = $this->stateStep();
            }
        } else {
            http_response_code(503);
        }
        require $this->root.'/resources/views/setup.php';
    }

    private function stateStep(): string
    {
        return $this->state['step'] ?? 'gate';
    }

    private function load(): void
    {
        if (is_file($this->journal)) {
            $state = json_decode(file_get_contents($this->journal), true, flags: JSON_THROW_ON_ERROR);
            if ($state['owner'] !== $this->owner || $state['release'] !== $this->release) {
                throw new InstallationProblem('The authorized operator, secret or release changed. Restore the matching private setup files before resuming.');
            }
            $this->state = $state;
        } else {
            if (file_exists($this->root.'/.shop-settings.json')) {
                throw new InstallationProblem('Existing application settings found. Restore the original key and follow the upgrade guide.');
            }
            $this->state = ['step' => 'database', 'revision' => 0, 'id' => bin2hex(random_bytes(32)), 'owner' => $this->owner, 'release' => $this->release, 'key' => 'base64:'.base64_encode(random_bytes(32)), 'config' => []];
            $this->save();
        }
    }

    private function save(): void
    {
        $this->state['revision']++;
        $this->writeFile($this->journal, json_encode($this->state, JSON_THROW_ON_ERROR), false);
    }

    private function writeFile(string $path, string $contents, bool $exclusive): void
    {
        $temp = tempnam(dirname($path), '.install-');
        try {
            if (file_put_contents($temp, $contents) !== strlen($contents) || ! chmod($temp, 0600)) {
                throw new RuntimeException;
            }
            if ($exclusive) {
                if (! link($temp, $path)) {
                    throw new InstallationProblem('An existing configuration file prevented installation. Preserve it and contact the operator.');
                }
            } elseif (! rename($temp, $path)) {
                throw new RuntimeException;
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function value(string $name, int $limit = 512): string
    {
        $value = $_POST[$name] ?? '';
        if (! is_string($value) || strlen($value) > $limit || preg_match('/[[:cntrl:]]/', $value)) {
            throw new InstallationProblem('A field has an unsupported length or control character. Check the form and try again.');
        }

        return $value;
    }

    private function host(string $name): string
    {
        $host = trim($this->value($name, 253));
        if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && ! filter_var($host, FILTER_VALIDATE_IP)) {
            throw new InstallationProblem('Enter a database or SMTP hostname without a scheme, path or port.');
        }

        return $host;
    }

    private function port(string $name): int
    {
        $port = filter_var($this->value($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (! $port) {
            throw new InstallationProblem('Enter a port between 1 and 65535.');
        }

        return $port;
    }

    private function advance(): void
    {
        switch ($this->state['step']) {
            case 'database':
                $name = $this->value('database', 64);
                if (! preg_match('/^[A-Za-z0-9_$-]+$/D', $name) || $this->value('db_user') === '') {
                    throw new InstallationProblem('Use the full database name and assigned user shown in cPanel.');
                }
                $settings = ['database.default' => 'mysql', 'database.connections.mysql.url' => null, 'database.connections.mysql.host' => $this->host('db_host'), 'database.connections.mysql.port' => $this->port('db_port'), 'database.connections.mysql.database' => $name, 'database.connections.mysql.username' => $this->value('db_user'), 'database.connections.mysql.password' => $this->value('db_password')];
                $database = new InstallationDatabase($settings);
                $this->state['engine'] = $database->version();
                $database->ensureEmpty();
                $this->state['config'] = $settings;
                $this->state['step'] = 'mail';
                break;
            case 'inbox':
                if ($this->value('action') === 'change') {
                    $this->state['step'] = 'mail';
                    break;
                }
                if ($this->value('received') !== 'yes') {
                    throw new InstallationProblem('Open the received test message before confirming inbox delivery.');
                }
                $this->state['step'] = 'admin';
                break;
            case 'mail':
                $this->testMail();
                $this->state['step'] = 'inbox';
                break;
            case 'admin':
                $this->boot();
                $input = [];
                foreach (['email', 'name', 'password', 'password_confirmation'] as $key) {
                    $input[$key] = $this->value($key);
                }
                if (! FirstPlatformAdmin::valid($input)) {
                    throw new InstallationProblem('Check your name, email and matching passwords. Use at least 12 characters including uppercase, lowercase, a number and a symbol.');
                }
                $this->state['admin'] = ['email' => strtolower(trim($input['email'])), 'name' => $input['name'], 'hash' => Hash::make($input['password'])];
                $this->state['step'] = 'ready';
                break;
            case 'ready':
            case 'migrating':
                $this->install();

                return;
            default:
                throw new InstallationProblem('This setup cannot be resumed automatically.');
        }
        $this->save();
    }

    private function boot(): void
    {
        $app = require $this->root.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        config(array_merge($this->state['config'], ['app.key' => $this->state['key'], 'app.debug' => false]));
    }

    private function testMail(): void
    {
        $origin = rtrim(trim($this->value('site_url')), '/');
        if (! filter_var($origin, FILTER_VALIDATE_URL) || $origin !== 'https://'.($_SERVER['HTTP_HOST'] ?? '') || parse_url($origin, PHP_URL_USER) || parse_url($origin, PHP_URL_PATH)) {
            throw new InstallationProblem('Use the exact HTTPS origin you are visiting, without a path or credentials.');
        }
        $name = trim($this->value('site_name', 100));
        $from = $this->value('sender', 254);
        $to = $this->value('recipient', 254);
        $mode = $this->value('mode');
        if ($name === '' || ! filter_var($from, FILTER_VALIDATE_EMAIL) || ! filter_var($to, FILTER_VALIDATE_EMAIL) || ! in_array($mode, ['smtp', 'smtps'], true)) {
            throw new InstallationProblem('Check the site name, both email addresses and SMTP encryption mode.');
        }
        $this->state['config'] = array_merge($this->state['config'], [
            'app.name' => $name, 'app.url' => $origin, 'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'scheme' => $mode, 'require_tls' => true, 'host' => $this->host('smtp_host'), 'port' => $this->port('smtp_port'), 'username' => $this->value('smtp_user'), 'password' => $this->value('smtp_password'), 'timeout' => 10, 'local_domain' => parse_url($origin, PHP_URL_HOST)],
            'mail.from.address' => $from, 'mail.from.name' => $name, 'catalog.image_binary' => $this->binary,
        ]);
        $this->boot();
        Mail::raw($name." accepted your SMTP settings.\nOpen the setup page and confirm receipt to continue.\nየኢሜይል ሙከራ · Qormaata imeelii", fn ($message) => $message->to($to)->subject($name.' — Setup delivery test'));
    }

    private function install(): void
    {
        $database = new InstallationDatabase($this->state['config']);
        $database->version();
        $database->claim($this->state['id'], $this->release, $this->state['step'] === 'ready');
        $this->boot();
        $this->state['step'] = 'migrating';
        $applied = Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->all() : [];
        if (isset($this->state['applying']) && ! in_array($this->state['applying'], $applied, true)) {
            throw new InstallationProblem('A migration started without a completion record. Preserve the database. Ask the provider to inspect the migration and restore to a separate target before continuing.');
        }
        $files = glob($this->root.'/database/migrations/*.php');
        $known = array_map(static fn (string $file): string => basename($file, '.php'), $files);
        if (array_diff($applied, $known) || array_diff(array_slice($known, 0, count($applied)), $applied)
            || (isset($this->state['completed']) && ! in_array($this->state['completed'], $applied, true))) {
            throw new InstallationProblem('The migration history does not match the recorded release and progress. Preserve the database and request operator review.');
        }
        foreach ($files as $file) {
            $migration = basename($file, '.php');
            if (in_array($migration, $applied, true)) {
                continue;
            }
            $this->state['applying'] = $migration;
            $this->save();
            if (Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => [$file], '--no-interaction' => true]) !== 0) {
                throw new InstallationProblem('Migration did not complete. Keep the database and check the recovery instructions.');
            }
            $this->state['completed'] = $migration;
            unset($this->state['applying']);
            $this->save();

            return;
        }
        DB::transaction(function (): void {
            $claim = DB::table('shop_installation')->where('id', $this->state['id'])->lockForUpdate()->firstOrFail();
            if ($claim->admin_id === null) {
                (new SubscriptionPlanSeeder)->run();
                $admin = $this->state['admin'];
                $user = FirstPlatformAdmin::create($admin['email'], $admin['name'], $admin['hash']);
                DB::table('shop_installation')->where('id', $claim->id)->update(['admin_id' => $user->id]);
            }
            if (DB::table('users')->where('id', DB::table('shop_installation')->value('admin_id'))->where('is_platform_admin', true)->count() !== 1 || DB::table('subscription_plans')->count() !== 3) {
                throw new InstallationProblem('The initial admin or three reference plans could not be verified. Preserve the database for review.');
            }
        });
        $settings = json_encode($this->state['config'], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $file = $this->root.'/.shop-settings.json';
        if (is_file($file)) {
            if (! hash_equals($settings, file_get_contents($file))) {
                throw new InstallationProblem('Existing protected settings differ from the recorded install. Preserve both files and contact the operator.');
            }
        } else {
            $this->writeFile($file, $settings, true);
        }
        $env = "APP_ENV=production\nAPP_DEBUG=false\nAPP_KEY=".$this->state['key']."\nSESSION_SECURE_COOKIE=true\nSESSION_DRIVER=file\nQUEUE_CONNECTION=sync\nCACHE_STORE=file\nLOG_LEVEL=warning\n";
        $this->writeFile($this->root.'/.env', $env, true);
        $this->state['step'] = 'complete';
        unlink($this->journal);
        unlink($this->private.'/setup-secret');
    }

    private function assetsMatch(): bool
    {
        foreach (['.env', '.git', '.shop-settings.json', 'artisan', 'vendor', 'app', 'database', 'storage', 'bootstrap'] as $private) {
            if (file_exists($this->public.'/'.$private) || is_link($this->public.'/'.$private)) {
                return false;
            }
        }
        $manifest = '/build/manifest.json';
        $canonical = $this->root.'/public'.$manifest;
        if (! is_file($this->public.'/index.php') || ! is_file($this->public.'/.htaccess') || ! is_file($canonical) || ! is_file($this->public.$manifest) || ! hash_equals(hash_file('sha256', $canonical), hash_file('sha256', $this->public.$manifest))) {
            return false;
        }
        if (! hash_equals($this->manifest['vite_manifest_sha256'] ?? '', hash_file('sha256', $canonical))) {
            return false;
        }
        foreach ($this->manifest['assets'] as $path => $digest) {
            $asset = $this->public.'/build/'.$path;
            if (! is_file($asset) || ! hash_equals($digest, hash_file('sha256', $asset))) {
                return false;
            }
        }
        $assets = json_decode(file_get_contents($canonical), true);
        foreach (['resources/css/app.css', 'resources/js/app.jsx'] as $entry) {
            if (! isset($assets[$entry]['file']) || ! is_file($this->public.'/build/'.$assets[$entry]['file'])) {
                return false;
            }
        }

        return true;
    }

    private function checkMedia(): bool
    {
        $candidates = ['/usr/bin/magick', '/usr/local/bin/magick', '/usr/bin/convert', '/usr/local/bin/convert'];
        $file = $this->private.'/setup-image-path';
        if (is_file($file) && ! is_link($file) && (fileperms($file) & 0077) === 0) {
            $configured = trim(file_get_contents($file));
            if (str_starts_with($configured, '/') && in_array(basename($configured), ['magick', 'convert'], true)) {
                array_unshift($candidates, $configured);
            }
        }
        foreach ($candidates as $binary) {
            if (! is_executable($binary) || ! function_exists('proc_open')) {
                continue;
            }
            $process = new Process([$binary, '-list', 'format']);
            $process->setTimeout(4);
            try {
                $process->run();
            } catch (Throwable) {
                continue;
            }
            $formats = $process->getOutput();
            if ($process->isSuccessful() && preg_match('/^\s*PNG\*?\s+\S+\s+rw/m', $formats) && preg_match('/^\s*JPEG\*?\s+\S+\s+r/m', $formats) && preg_match('/^\s*WEBP\*?\s+\S+\s+r/m', $formats)) {
                $this->binary = $binary;

                return true;
            }
        }

        return false;
    }
}
