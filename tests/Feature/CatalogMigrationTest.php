<?php

namespace Tests\Feature;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\SaleBatchAllocation;
use App\Models\Supplier;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_upgrade_adds_lifecycle_metadata_without_altering_existing_business_values(): void
    {
        Schema::dropAllTables();
        $upgrade = null;
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (str_contains($path, 'add_catalog_lifecycle_and_import_previews')) {
                $upgrade = $path;
                break;
            }
            (require $path)->up();
        }
        $owner = User::factory()->owner()->create();
        app(TenantContext::class)->runForUser($owner, function (): void {
            Supplier::factory()->create();
            $product = Product::factory()->create(['unit' => 'pcs', 'selling_price' => '123.45']);
            $item = InventoryBatchItem::factory()->create(['product_id' => $product->id, 'qty_received' => 10, 'qty_remaining' => 7, 'landed_unit_cost' => '12.3456']);
            SaleBatchAllocation::factory()->create(['inventory_batch_item_id' => $item->id]);
        });
        $before = [];
        foreach (['users', 'tenants', 'subscription_plans', 'products', 'categories', 'suppliers', 'inventory_batches', 'inventory_batch_items', 'sales', 'sale_lines', 'sale_batch_allocations'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        (require $upgrade)->up();
        foreach ($before as $table => $records) {
            $after = DB::table($table)->orderBy('id')->get()->map(function ($row) use ($table): array {
                $data = (array) $row;
                if (in_array($table, ['products', 'categories', 'suppliers'], true)) {
                    $this->assertNull($data['archived_at']);
                    $this->assertSame(1, (int) $data['lock_version']);
                    unset($data['archived_at'], $data['lock_version']);
                }
                if ($table === 'products') {
                    $this->assertNull($data['image_path']);
                    unset($data['image_path']);
                }

                return $data;
            })->all();
            $this->assertSame($records, $after, $table.' must be preserved');
        }
        $this->assertDatabaseCount('catalog_imports', 0);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        }
    }
}
