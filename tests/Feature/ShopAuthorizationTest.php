<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopAuthorizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, array{string, array<string, bool>}> */
    public static function roles(): array
    {
        return [
            'owner' => ['owner', ['staff.manage' => true, 'shop.settings.update' => true, 'sales.create' => true, 'costs.view' => true, 'reports.financial' => true]],
            'manager' => ['manager', ['staff.manage' => false, 'shop.settings.update' => false, 'sales.create' => true, 'costs.view' => true, 'reports.financial' => false]],
            'cashier' => ['cashier', ['staff.manage' => false, 'shop.settings.update' => false, 'sales.create' => true, 'costs.view' => false, 'reports.financial' => false]],
            'storekeeper' => ['storekeeper', ['staff.manage' => false, 'shop.settings.update' => false, 'sales.create' => false, 'costs.view' => true, 'reports.financial' => false]],
            'accountant' => ['accountant', ['staff.manage' => false, 'shop.settings.update' => false, 'sales.create' => false, 'costs.view' => true, 'reports.financial' => true]],
            'platform' => ['super_admin', ['staff.manage' => false, 'shop.settings.update' => false, 'sales.create' => false, 'costs.view' => false, 'reports.financial' => false]],
        ];
    }

    #[DataProvider('roles')]
    public function test_approved_role_ceiling_is_server_enforced_with_valid_tenant(string $role, array $expected): void
    {
        $shop = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $role === 'super_admin' ? null : $shop->id, 'role' => $role]);
        $this->withinTenant($shop, function () use ($user, $expected): void {
            foreach ($expected as $key => $allowed) {
                $this->assertSame($allowed, Gate::forUser($user)->allows($key), $key);
            }$this->assertFalse(Gate::forUser($user)->allows('unknown'));
        });
        $this->assertFalse(Gate::forUser($user)->allows('platform.tenants.manage'));
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_all_declared_capabilities_follow_approved_matrix_without_implicit_own_access(): void
    {
        $shop = Tenant::factory()->create();
        $roles = ['super_admin', 'owner', 'manager', 'cashier', 'storekeeper', 'accountant'];
        foreach ($roles as $column => $role) {
            $user = User::factory()->create(['role' => $role, 'tenant_id' => $role === 'super_admin' ? null : $shop->id, 'is_platform_admin' => $role === 'super_admin']);
            $this->withinTenant($shop, function () use ($user, $column, $role): void {
                foreach (file(base_path('docs/architecture/ROLE_PERMISSION_MATRIX.md')) as $line) {
                    if (! str_starts_with($line, '| `')) {
                        continue;
                    }$cells = array_map('trim', explode('|', trim($line)));
                    if (count($cells) !== 9) {
                        continue;
                    }
                    preg_match_all('/`([^`]+)`/', $cells[1], $keys);
                    foreach ($keys[1] as $key) {
                        $cell = $cells[$column + 2];
                        $expected = $role === 'super_admin' ? ($cell === 'P' && $key !== 'shop.view') : $cell === 'Y';
                        $this->assertSame($expected, Gate::forUser($user)->allows($key), $role.' '.$key);
                    }
                }
            });
        }
    }

    public function test_platform_grant_requires_explicit_flag_enabled_verified_and_tenantless_identity(): void
    {
        $user = User::factory()->superAdmin()->create();
        $this->withSession(['auth_version' => 1])->actingAs($user)->get('/platform/shops')->assertForbidden();
        $this->get('/platform/shops/999999')->assertForbidden();
        $this->get('/platform/shops/'.Tenant::factory()->create()->id)->assertForbidden();
        $user->forceFill(['is_platform_admin' => true])->save();
        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->get('/platform/shops')->assertOk();
        $this->get('/shop')->assertForbidden();
        $this->assertNull(app(TenantContext::class)->get());
        $ordinary = User::factory()->owner()->create(['is_platform_admin' => true]);
        $this->assertFalse(app(Capabilities::class)->platform($ordinary));
        $this->assertGuestBoundary();
    }

    private function assertGuestBoundary(): void
    {
        auth()->logout();
        $this->get('/platform/shops')->assertRedirect('/login');
        $this->get('/shop')->assertRedirect('/login');
    }

    public function test_deny_only_restrictions_unknown_schema_and_cross_tenant_resources_cannot_grant(): void
    {
        $shop = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $this->withinTenant($shop, function () use ($owner, $other): void {
            $this->assertTrue(Gate::forUser($owner)->allows('shop.settings.update'));
            $this->assertFalse(Gate::forUser($owner)->allows('shop.settings.update', $other));
            foreach ([['allow' => '*'], ['schema_version' => 1, 'denied' => ['unknown']], ['schema_version' => 1, 'denied' => ['shop.settings.update']]] as $restrictions) {
                $owner->forceFill(['permissions_json' => $restrictions])->save();
                $this->assertFalse(Gate::forUser($owner)->allows('shop.settings.update'));
            }
        });
        $this->assertFalse(Gate::forUser($owner)->allows('shop.view'));
    }

    public function test_expiry_preserves_owner_accountant_reads_and_hides_public_shop_but_rejects_growth(): void
    {
        $this->freezeTime();
        $shop = Tenant::factory()->create(['assignment_ends_at' => now()]);
        foreach (['owner' => 200, 'accountant' => 200, 'cashier' => 403, 'manager' => 403, 'storekeeper' => 403] as $role => $status) {
            $user = User::factory()->create(['tenant_id' => $shop->id, 'role' => $role]);
            $this->withSession(['auth_version' => 1])->actingAs($user)->get('/shop')->assertStatus($status);
            $this->withinTenant($shop, function () use ($user): void {
                $this->assertFalse(Gate::forUser($user)->allows('staff.manage'));
                $this->assertFalse(Gate::forUser($user)->allows('shop.settings.update'));
                $this->assertFalse(Gate::forUser($user)->allows('sales.create'));
            });
        }
        auth()->logout();
        $this->get('/')->assertInertia(fn ($page) => $page->where('stats.shops', 0)->where('stats.products', 0)->etc());
    }

    public function test_missing_plan_and_unknown_features_fail_closed_while_existing_inactive_plan_snapshot_survives(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $plans = app(PlanEligibility::class);
        $shop->plan->update(['is_active' => false]);
        $this->assertTrue($plans->valid($shop));
        $snapshot = $shop->plan_snapshot_json;
        $snapshot['features']['walk_in_pos'] = false;
        $shop->forceFill(['plan_snapshot_json' => $snapshot])->save();
        $this->withinTenant($shop, fn () => $this->assertFalse(Gate::forUser($owner)->allows('sales.create')));
        $shop->forceFill(['plan_snapshot_json' => null])->save();
        $this->withinTenant($shop, fn () => $this->assertFalse(Gate::forUser($owner)->allows('shop.view')));
        $this->get('/')->assertInertia(fn ($page) => $page->where('stats.shops', 0)->etc());
    }

    public function test_bootstrap_creates_new_unverified_platform_identity_and_cannot_promote_existing_accounts(): void
    {
        $existing = User::factory()->owner()->create();
        $this->artisan('platform:bootstrap-admin', ['email' => $existing->email, 'name' => 'Existing', '--confirm-new-platform' => true])->expectsQuestion('New password (never printed)', 'Secure-Platform-123')->expectsQuestion('Confirm new password', 'Secure-Platform-123')->assertFailed();
        $this->assertFalse((bool) $existing->fresh()->is_platform_admin);
        $this->artisan('platform:bootstrap-admin', ['email' => 'platform@example.test', 'name' => 'Platform', '--confirm-new-platform' => true])->expectsQuestion('New password (never printed)', 'Secure-Platform-123')->expectsQuestion('Confirm new password', 'Secure-Platform-123')->assertSuccessful();
        $user = User::query()->where('email', 'platform@example.test')->sole();
        $this->assertTrue($user->is_platform_admin);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->tenant_id);
        $this->assertFalse($user->hasVerifiedEmail());
    }
}
