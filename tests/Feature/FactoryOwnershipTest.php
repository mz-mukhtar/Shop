<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleBatchAllocation;
use App\Models\SaleLine;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FactoryOwnershipTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_factories_reuse_explicit_tenant_for_all_parent_graphs(): void
    {
        $tenant = Tenant::factory()->create();
        $this->withinTenant($tenant, function () use ($tenant): void {
            foreach ([Category::class, Customer::class, Supplier::class, Expense::class, Product::class, InventoryBatch::class, InventoryBatchItem::class, Sale::class, SaleLine::class] as $class) {
                $record = $class::factory()->create();
                $this->assertSame($tenant->id, (int) $record->tenant_id);
            }
            $product = Product::query()->first();
            $this->assertSame($tenant->id, (int) $product->category->tenant_id);
            $batch = InventoryBatch::query()->first();
            $this->assertSame($tenant->id, (int) $batch->supplier->tenant_id);
            $sale = Sale::query()->first();
            $this->assertSame($tenant->id, (int) $sale->cashier->tenant_id);
            $allocation = SaleBatchAllocation::factory()->create();
            $this->assertNotNull($allocation->inventoryBatchItem);
            $this->assertSame((int) $allocation->inventoryBatchItem->product_id, (int) $allocation->saleLine->product_id);
            $this->assertFalse($allocation->saleLine->is_custom_item);
        });
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        }
        $this->assertDatabaseCount('tenants', 1);
    }

    public function test_user_and_otp_factory_states_have_explicit_consistent_identity(): void
    {
        $user = User::factory()->create();
        $this->assertNotNull($user->tenant_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->is_otp_verified);
        $admin = User::factory()->superAdmin()->create();
        $this->assertNull($admin->tenant_id);
        $otp = OtpCode::factory()->create();
        $this->assertSame(strtolower($otp->user->email), $otp->target_email_or_phone);
        $this->assertNull($otp->user->email_verified_at);
        $this->assertFalse($otp->user->is_otp_verified);
        $this->assertTrue(Hash::check('012345', $otp->code));
        $this->assertArrayNotHasKey('code', $otp->toArray());
    }
}
