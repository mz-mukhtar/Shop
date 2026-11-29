<?php

use App\Services\InstallationDatabase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

$cli = PHP_SAPI === 'cli';
$root = $cli ? getcwd() : app()->basePath();
if (! preg_match('~\A/tmp/ethionext-phase3-[a-zA-Z0-9_]+/ethionext-shop\z~', $root) || ! is_file($root.'/.shop-settings.json')) {
    throw new RuntimeException('A dedicated extracted installer fixture is required.');
}
$settings = json_decode(file_get_contents($root.'/.shop-settings.json'), true, flags: JSON_THROW_ON_ERROR);
if ($settings['database.connections.mysql.database'] !== 'shop_fresh' || $settings['database.connections.mysql.host'] !== '127.0.0.1'
    || $settings['database.connections.mysql.username'] !== 'shop_operator' || $settings['database.connections.mysql.port'] < 1024) {
    throw new RuntimeException('The disposable cPanel user and loopback database are required.');
}
if ($cli) {
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
}
$sample = static fn (PDO $pdo): array => $pdo->query('SELECT CONNECTION_ID() AS id, @@SESSION.sql_mode AS mode,
    @@character_set_connection AS charset, DATABASE() AS db, @@GLOBAL.sql_mode AS server_mode')->fetch(PDO::FETCH_ASSOC);
$result = [];
if ($cli) {
    // A sibling empty schema exercises real CLI migrations on the same ordinary user.
    config(['database.connections.mysql.database' => 'shop_cli']);
    DB::purge();
    Event::listen(MigrationStarted::class, static function () use (&$result, $sample): void {
        $result['migration'] = $sample(DB::connection()->getPdo());
    });
    if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0 || ! isset($result['migration'])) {
        throw new RuntimeException('Fresh CLI migration did not complete.');
    }
    foreach ([1, 2] as $attempt) {
        $result['installer'.$attempt] = $sample((new InstallationDatabase($settings))->connection);
    }
}
$result['connected'] = $sample(DB::connection()->getPdo());
DB::reconnect();
$result['reconnected'] = $sample(DB::connection()->getPdo());
file_put_contents(dirname($root).'/'.($cli ? 'cli' : 'web').'-session.json', json_encode($result, JSON_THROW_ON_ERROR));
