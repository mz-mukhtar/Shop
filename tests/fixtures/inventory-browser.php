<?php

use App\Models\Supplier;
use App\Models\User;
use App\Services\CatalogService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;

$database = (string) getenv('DB_DATABASE');
if (getenv('ETHIONEXT_BROWSER_FIXTURE') !== '1' || getenv('DB_CONNECTION') !== 'sqlite' || ! preg_match('~\A/tmp/ethionext-phase3-[a-zA-Z0-9_]+/browser\.sqlite\z~', $database) || ! is_file($database)) {
    throw new RuntimeException('Use only the existing disposable browser fixture.');
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $database || ! str_starts_with(storage_path(), dirname($database).'/')) {
    throw new RuntimeException('Browser fixture is not isolated.');
}
$owner = User::where('email', 'catalog-owner@example.test')->sole();
$info = $app->make(TenantContext::class)->runForUser($owner, function () use ($owner, $app): array {
    $supplier = Supplier::factory()->create(['name' => 'Inventory browser supplier']);
    $products = [];
    foreach (['pcs' => 'Bolts', 'kg' => 'Flour'] as $unit => $name) {
        $products[] = $app->make(CatalogService::class)->product($owner, ['name' => 'Inventory '.$name, 'sku' => 'INV-'.strtoupper($unit), 'unit' => $unit, 'selling_price' => '20.00'])->id;
    }

    return ['supplier' => $supplier->id, 'products' => $products];
});
file_put_contents(dirname($database).'/inventory-info.json', json_encode($info, JSON_THROW_ON_ERROR));
echo "Inventory browser fixture ready.\n";
