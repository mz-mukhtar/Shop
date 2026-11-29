<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_account_upgrade_preserves_every_legacy_field_and_disables_all_accounts_pending_review(): void
    {
        Schema::dropAllTables();
        $upgrade = null;
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (str_contains($path, 'add_account_security_and_recovery_links')) {
                $upgrade = $path;
            } elseif (basename($path) < '2026_11_15_000052') {
                (require $path)->up();
            }
        }
        $hash = Hash::make('Legacy-Password-123');
        DB::table('tenants')->insert(['id' => 45, 'name' => 'Legacy shop', 'slug' => 'legacy-shop', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[51, 45, 'owner'], [52, null, 'cashier'], [53, null, 'super_admin']] as [$id, $tenant, $role]) {
            DB::table('users')->insert(['id' => $id, 'name' => 'Legacy account', 'email' => "legacy{$id}@example.test", 'password' => $hash, 'email_verified_at' => now(), 'tenant_id' => $tenant, 'role' => $role, 'remember_token' => 'legacy-token', 'created_at' => now(), 'updated_at' => now()]);
        }
        $before = DB::table('users')->orderBy('id')->get()->map(fn (object $user): array => (array) $user)->all();
        (require $upgrade)->up();
        $after = DB::table('users')->orderBy('id')->get()->map(function (object $user): array {
            $this->assertSame(0, (int) $user->is_active);
            $this->assertSame(1, (int) $user->session_version);
            $this->assertNull($user->last_login_at);
            $data = (array) $user;
            unset($data['is_active'], $data['session_version'], $data['last_login_at']);

            return $data;
        })->all();
        $this->assertSame($before, $after);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        }
        $this->assertSame(0, DB::table('account_links')->count());
        $this->assertSame(0, DB::table('account_link_budgets')->count());
        if (DB::getDriverName() === 'mysql') {
            $this->assertStringContainsString('STRICT', DB::selectOne('SELECT @@sql_mode AS mode')->mode);
        }
    }
}
