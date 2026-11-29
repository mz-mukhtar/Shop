<?php

use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
$storekeeper = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'storekeeper', 'email' => 'inventory-storekeeper@example.test', 'password' => 'Inventory-Storekeeper-123']);
$info = $app->make(TenantContext::class)->runForUser($owner, function () use ($owner, $app): array {
    $supplier = Supplier::factory()->create(['name' => 'Inventory browser supplier']);
    $products = [];
    foreach (['pcs' => 'Bolts', 'kg' => 'Flour'] as $unit => $name) {
        $products[] = $app->make(CatalogService::class)->product($owner, ['name' => ($unit === 'kg' ? 'Z ' : '').'Inventory '.$name, 'barcode' => 'CODE-'.strtoupper($unit), 'sku' => 'INV-'.strtoupper($unit), 'unit' => $unit, 'selling_price' => '20.00'])->id;
    }

    for ($i = 0; $i < 501; $i++) {
        $rows[] = ['tenant_id' => $owner->tenant_id, 'name' => 'Shelf item '.$i, 'sku' => 'SHELF-'.$i, 'unit' => 'pcs', 'selling_price' => '1.00', 'is_published_publicly' => false];
    }
    foreach (array_chunk($rows, 80) as $chunk) {
        DB::table('products')->insert($chunk);
    }
    $receipt = $app->make(InventoryService::class)->draft($owner, [
        'operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-15',
        'transport_total' => '0', 'labor_total' => '0',
        'lines' => [['product_id' => $products[0], 'unit' => 'pcs', 'quantity' => '1', 'unit_purchase_cost' => '10', 'stock_status' => 'saleable']],
    ]);

    return ['supplier' => $supplier->id, 'products' => $products, 'conflict_receipt' => $receipt->id];
});
file_put_contents(dirname($database).'/inventory-info.json', json_encode($info, JSON_THROW_ON_ERROR));
echo "Inventory browser fixture ready.\n";

$retailShop = Tenant::factory()->create(['name' => 'Z Synthetic retail counter', 'slug' => 'cash-retail-fixture', 'plan_id' => $owner->tenant->plan_id]);
$retailer = User::factory()->owner()->create(['tenant_id' => $retailShop->id, 'username' => 'cash-retail-owner', 'email' => 'cash-owner@example.test', 'password' => 'Retail-Owner-123']);
User::factory()->create(['tenant_id' => $retailShop->id, 'name' => 'Counter shopkeeper', 'role' => 'storekeeper', 'email' => 'counter-returns@example.test', 'password' => 'Counter-Returns-123']);
$retailer->tenant->update(['is_public_in_directory' => true, 'tax_mode' => 'none']);
$cashFixture = $app->make(TenantContext::class)->runForUser($retailer, function () use ($retailer, $app): array {
    $item = $app->make(CatalogService::class)->product($retailer, ['name' => 'Counter coffee', 'sku' => 'POS-C', 'barcode' => 'POS-12345', 'unit' => 'pcs', 'selling_price' => '100.00', 'is_published_publicly' => true]);
    $supplier = Supplier::factory()->create();
    $drafts = [];
    foreach ([['2', '40'], ['3', '50']] as [$quantity,$cost]) {
        $inventory = $app->make(InventoryService::class);
        $draft = $inventory->draft($retailer, ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-29', 'transport_total' => '0', 'labor_total' => '0', 'lines' => [['product_id' => $item->id, 'unit' => 'pcs', 'quantity' => $quantity, 'unit_purchase_cost' => $cost, 'stock_status' => 'saleable']]]);
        $drafts[] = $draft->id;
    }

    return ['product' => $item->id, 'tenant' => $retailer->tenant_id, 'drafts' => $drafts];
});
file_put_contents(dirname($database).'/cash-fixture.json', json_encode($cashFixture, JSON_THROW_ON_ERROR));
