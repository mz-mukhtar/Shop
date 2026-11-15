<?php

require __DIR__.'/../vendor/autoload.php';

if (getenv('APP_ENV') !== 'testing' || is_file(__DIR__.'/../bootstrap/cache/config.php')) {
    throw new RuntimeException('Tests require APP_ENV=testing and no cached application configuration.');
}

$mysql = getenv('ETHIONEXT_TEST_MYSQL') === '1';
if ($mysql) {
    if (getenv('DB_CONNECTION') !== 'mysql'
        || ! preg_match('/\Aethionext_phase1_test_[a-f0-9]{8}\z/', (string) getenv('DB_DATABASE'))
        || getenv('DB_HOST') !== '127.0.0.1'
        || (int) getenv('DB_PORT') < 1024
        || getenv('DB_USERNAME') !== 'ethionext_test'
        || ! getenv('DB_PASSWORD')) {
        throw new RuntimeException('MariaDB tests require the explicitly opted-in disposable loopback test container.');
    }
} elseif (getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:') {
    throw new RuntimeException('Default tests require an isolated SQLite :memory: database.');
}

$runtime = sys_get_temp_dir().'/ethionext-tests-'.getmypid().'-'.bin2hex(random_bytes(4));
foreach (['app/private', 'app/public', 'framework/views', 'framework/cache/data', 'framework/sessions', 'logs', 'bootstrap'] as $directory) {
    mkdir($runtime.'/'.$directory, 0700, true);
}
$settings = [
    'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'DB_URL' => '',
    'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'LOG_CHANNEL' => 'null',
    'LARAVEL_STORAGE_PATH' => $runtime,
    'VIEW_COMPILED_PATH' => $runtime.'/framework/views',
];
foreach (['SERVICES', 'PACKAGES', 'CONFIG', 'EVENTS', 'ROUTES'] as $cache) {
    $settings['APP_'.$cache.'_CACHE'] = $runtime.'/bootstrap/'.strtolower($cache).'.php';
}
foreach ($settings as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
