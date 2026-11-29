<?php

namespace Tests\Feature;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\SaleBatchAllocation;
use App\Models\User;
use App\Services\LegacyNumericConversion;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventoryMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_legacy_upgrade_preserves_originals_and_is_restartable_without_invented_pools(): void
    {
        Schema::dropAllTables();
        $pending = [];
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (str_contains($path, '210058') || str_contains($path, '210059')) {
                $pending[] = $path;
            } else {
                (require $path)->up();
            }
        }
        $owner = User::factory()->owner()->create();
        $this->withinTenant($owner->tenant, function (): void {
            $product = Product::factory()->create(['unit' => 'pcs', 'selling_price' => '123.45', 'low_stock_threshold' => 4]);
            $item = InventoryBatchItem::factory()->create(['product_id' => $product->id, 'qty_received' => 10, 'qty_remaining' => 7, 'landed_unit_cost' => '12.3456']);
            SaleBatchAllocation::factory()->create(['inventory_batch_item_id' => $item->id]);
        });
        $before = [];
        foreach (['users', 'tenants', 'products', 'inventory_batches', 'inventory_batch_items', 'sales', 'sale_lines', 'sale_batch_allocations'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        foreach ($pending as $path) {
            (require $path)->up();
        }
        foreach ($before as $table => $records) {
            foreach ($records as $record) {
                $after = (array) DB::table($table)->where('id', $record['id'])->first();
                $this->assertSame($record, array_intersect_key($after, $record), $table.' original snapshots');
            }
        }
        $item = DB::table('inventory_batch_items')->sole();
        $this->assertSame(10000, (int) $item->qty_received_milli);
        $this->assertSame(7000, (int) $item->qty_remaining_milli);
        $this->assertNull($item->purchase_remaining_cost4);
        $this->assertSame('legacy', $item->stock_status);
        $this->assertNull(DB::table('inventory_batches')->value('available_at'));
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('tenant_operations', 0);
        (require $pending[0])->up();
        $this->assertSame(7000, (int) DB::table('inventory_batch_items')->value('qty_remaining_milli'));
        $this->assertDatabaseCount('sale_batch_allocations', count($before['sale_batch_allocations']));
        if (DB::getDriverName() === 'sqlite') {
            $this->assertDatabaseHas('numeric_conversion_audits', ['source_table' => 'inventory_batch_items', 'source_column' => 'landed_unit_cost', 'status' => 'blocked', 'reason' => 'sqlite_real_precision_requires_evidence']);
            $this->assertNull($item->landed_unit_cost4);
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        } else {
            $this->assertSame(123456, (int) $item->landed_unit_cost4);
        }
    }

    public function test_partial_conflicting_and_out_of_bound_conversions_are_blocked_not_overwritten(): void
    {
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            (require $path)->up();
        }
        $owner = User::factory()->owner()->create();
        $product = $this->withinTenant($owner->tenant, fn () => Product::factory()->create(['unit' => 'pcs', 'selling_price' => '10', 'low_stock_threshold' => 5]));
        DB::table('products')->where('id', $product->id)->update(['low_stock_threshold_milli' => 123, 'selling_price' => '9999999999.99']);
        app(LegacyNumericConversion::class)->run();
        $this->assertSame(123, (int) DB::table('products')->value('low_stock_threshold_milli'));
        $this->assertNull(DB::table('products')->value('selling_price_minor'));
        $this->assertDatabaseHas('numeric_conversion_audits', ['source_table' => 'products', 'source_column' => 'low_stock_threshold', 'status' => 'blocked', 'reason' => 'conflicting_partial_conversion']);
        $this->assertDatabaseHas('numeric_conversion_audits', ['source_table' => 'products', 'source_column' => 'selling_price', 'status' => 'blocked']);
    }
}
