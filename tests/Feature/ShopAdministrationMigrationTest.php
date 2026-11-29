<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopAdministrationMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_upgrade_preserves_existing_accounts_tenants_and_plans_without_granting_platform_or_snapshots(): void
    {
        Schema::dropAllTables();
        $upgrade = null;
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (str_contains($path, 'add_shop_administration_and_invitation_state')) {
                $upgrade = $path;
            } else {
                (require $path)->up();
            }
        }
        DB::table('subscription_plans')->insert(['id' => 81, 'name' => 'Legacy', 'slug' => 'legacy', 'price_monthly' => '250.00', 'max_users' => 3, 'max_products' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tenants')->insert(['id' => 71, 'plan_id' => 81, 'name' => 'Legacy shop', 'slug' => 'legacy', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->insert(['id' => 61, 'name' => 'Legacy identity', 'email' => 'legacy@example.test', 'password' => Hash::make('Legacy-Password-123'), 'tenant_id' => 71, 'role' => 'owner', 'is_active' => true, 'session_version' => 5, 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $user = (array) DB::table('users')->sole();
        $shop = (array) DB::table('tenants')->sole();
        $plan = (array) DB::table('subscription_plans')->sole();
        $this->get('/')->assertInertia(fn ($page) => $page->component('Welcome')->where('stats.shops', 0)->where('stats.products', 0)->etc());
        (require $upgrade)->up();
        $afterUser = (array) DB::table('users')->sole();
        $this->assertSame(0, (int) $afterUser['is_platform_admin']);
        unset($afterUser['is_platform_admin']);
        $this->assertSame($user, $afterUser);
        $afterShop = (array) DB::table('tenants')->sole();
        foreach (['assignment_starts_at', 'assignment_ends_at', 'plan_snapshot_json'] as $key) {
            $this->assertNull($afterShop[$key]);
            unset($afterShop[$key]);
        }$this->assertSame($shop, $afterShop);
        $this->assertSame($plan, (array) DB::table('subscription_plans')->sole());
        $this->assertDatabaseCount('staff_invitations', 0);
        $this->assertDatabaseCount('administration_events', 0);
        $this->assertDatabaseCount('platform_controls', 1);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        } else {
            $this->assertStringContainsString('STRICT', DB::selectOne('SELECT @@sql_mode AS mode')->mode);
        }
    }
}
