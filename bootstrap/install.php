<?php

use App\Services\BrowserInstallation;

// This check runs before Composer, Laravel's encrypted cookies and database sessions.
(static function (): void {
    $root = dirname(__DIR__);
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $setup = rtrim((string) $path, '/') === '/setup';
    $live = file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')
        || getenv('APP_KEY') || isset($_ENV['APP_KEY']) || isset($_SERVER['APP_KEY']);
    if ($live || ! is_file($root.'/RELEASE.json')) {
        if ($setup) {
            http_response_code(404);
            exit;
        }

        return;
    }

    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    ini_set('display_errors', '0');
    umask(0077);
    if (! in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true) || empty($_SERVER['REMOTE_USER'])) {
        http_response_code(403);
        exit('Setup requires HTTPS and verified cPanel Directory Privacy. Ask the host to pass the authenticated operator to PHP.');
    }
    if (! $setup) {
        if ($path === '/' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            header('Location: /setup', true, 303);
        } else {
            http_response_code(503);
        }
        exit;
    }
    $public = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    if ($public === '' || $public === $root || str_starts_with($root.'/', $public.'/')
        || (str_starts_with($public.'/', $root.'/') && $public !== realpath($root.'/public'))) {
        http_response_code(503);
        exit('Correct the domain document root in cPanel. Only the public directory or its separate public copy may be served.');
    }
    if (PHP_VERSION_ID < 80401 || PHP_VERSION_ID >= 90000 || PHP_INT_SIZE !== 8) {
        http_response_code(503);
        exit('Select 64-bit PHP 8.4.1 or later in the PHP 8 series in MultiPHP Manager.');
    }
    $missing = array_filter(explode(' ', 'ctype curl dom fileinfo filter hash json libxml mbstring openssl pcre PDO pdo_mysql session tokenizer xml'), fn ($ext) => ! extension_loaded($ext));
    if ($missing) {
        http_response_code(503);
        exit('Enable these PHP extensions for this domain: '.htmlspecialchars(implode(', ', $missing)));
    }

    try {
        require_once $root.'/vendor/autoload.php';
        (new BrowserInstallation($root, $public))->handle();
    } catch (Throwable $exception) {
        error_log('Shop installer stopped: '.$exception::class);
        http_response_code(503);
        echo 'Setup stopped safely. Check the private directory permissions and PHP requirements, then reopen setup. Keep all existing files and database records.';
    }
    exit;
})();
