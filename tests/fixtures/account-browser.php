<?php

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

$database = (string) getenv('DB_DATABASE');
if (getenv('ETHIONEXT_BROWSER_FIXTURE') !== '1' || getenv('DB_CONNECTION') !== 'sqlite'
    || ! preg_match('~\A/tmp/ethionext-phase2-[a-zA-Z0-9_]+/browser\.sqlite\z~', $database)
    || is_file($database)) {
    throw new RuntimeException('Browser fixtures require a new isolated Phase 2 SQLite file.');
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
touch($database);
Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
User::factory()->unverified()->create([
    'name' => 'Browser Test Account', 'email' => 'browser@example.test', 'password' => 'Browser-Password-123',
]);
foreach (['Browser shop A', 'Browser shop B'] as $name) {
    $tenant = Tenant::factory()->create(['name' => $name]);
    $app->make(TenantContext::class)->runForTenant($tenant, function (): void {
        Product::factory()->create(['name' => 'Browser product', 'selling_price' => '125.50']);
    });
}
echo "Disposable browser database prepared.\n";
