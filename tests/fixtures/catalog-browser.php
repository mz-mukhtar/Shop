<?php

use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$database = (string) getenv('DB_DATABASE');
if (getenv('ETHIONEXT_BROWSER_FIXTURE') !== '1' || getenv('DB_CONNECTION') !== 'sqlite' || ! preg_match('~\A/tmp/ethionext-phase3-[a-zA-Z0-9_]+/browser\.sqlite\z~', $database) || is_file($database)) {
    throw new RuntimeException('A new isolated Phase 3 browser database is required.');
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
$searchShop = Tenant::factory()->create(['name' => 'A Coffee Cooperative', 'category' => 'Coffee', 'phone' => '+251911000002']);
$app->make(TenantContext::class)->runForTenant($searchShop, function (): void {
    foreach (range(1, 15) as $number) {
        Product::factory()->create(['name' => sprintf('Shelf coffee %02d', $number), 'selling_price' => '52.25']);
    }
});
$catalogOwner = User::factory()->owner()->create(['name' => 'Catalog Owner', 'email' => 'catalog-owner@example.test', 'password' => 'Catalog-Owner-123']);
$newShop = Tenant::factory()->create(['phone' => '+251911000001', 'name' => 'Abdi Coffee and Household Supplies '.str_repeat('LongShopName', 5)]);
User::factory()->owner()->unverified()->create(['tenant_id' => $newShop->id, 'email' => 'new-owner@example.test', 'password' => 'New-Owner-123']);
foreach ([$newShop, $searchShop] as $publicShop) {
    DB::table('public_shop_contacts')->insert(['tenant_id' => $publicShop->id, 'fingerprint' => $publicShop->contactHash()]);
}
$cashier = User::factory()->create(['tenant_id' => $catalogOwner->tenant_id, 'role' => 'cashier', 'email' => 'catalog-cashier@example.test', 'password' => 'Catalog-Cashier-123']);
$foreignProduct = $app->make(TenantContext::class)->runForTenant($foreign, fn () => Product::factory()->create(['name' => 'Foreign private product']));
file_put_contents(dirname($database).'/browser-info.json', json_encode(['plan_id' => $plan->id, 'foreign_staff_id' => $staff->id, 'foreign_product_id' => $foreignProduct->id], JSON_THROW_ON_ERROR));
echo "Synthetic catalog and administration fixtures ready.\n";
