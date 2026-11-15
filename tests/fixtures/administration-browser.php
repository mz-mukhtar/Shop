<?php

use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

$database = (string) getenv('DB_DATABASE');
if (getenv('ETHIONEXT_BROWSER_FIXTURE') !== '1' || getenv('DB_CONNECTION') !== 'sqlite' || ! preg_match('~\A/tmp/ethionext-phase2b-[a-zA-Z0-9_]+/browser\.sqlite\z~', $database) || is_file($database)) {
    throw new RuntimeException('A new isolated Phase 2B browser database is required.');
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $database
    || ! str_starts_with(storage_path(), dirname($database).'/') || config('cache.default') !== 'file'
    || ! str_starts_with((string) config('cache.stores.file.path'), dirname($database).'/')) {
    throw new RuntimeException('Browser fixture configuration is not isolated.');
}
touch($database);
Artisan::call('cache:clear', ['--no-interaction' => true]);
Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
User::factory()->superAdmin()->create(['name' => 'Browser Platform', 'email' => 'platform-browser@example.test', 'password' => 'Platform-Browser-123', 'is_platform_admin' => true]);
$plan = SubscriptionPlan::factory()->create(['name' => 'Browser approved plan', 'max_users' => 3, 'features_json' => array_fill_keys(PlanEligibility::FEATURES, true)]);
$foreign = Tenant::factory()->create(['name' => 'Other browser shop', 'is_public_in_directory' => false]);
$staff = User::factory()->create(['tenant_id' => $foreign->id]);
$browser = User::factory()->unverified()->create(['name' => 'Browser Test Account', 'email' => 'browser@example.test', 'password' => 'Browser-Password-123']);
$app->make(TenantContext::class)->runForTenant($browser->tenant, fn () => Product::factory()->create(['name' => 'Browser public product', 'selling_price' => '125.50']));
file_put_contents(dirname($database).'/browser-info.json', json_encode(['plan_id' => $plan->id, 'foreign_staff_id' => $staff->id], JSON_THROW_ON_ERROR));
echo "Synthetic administration fixtures ready.\n";
