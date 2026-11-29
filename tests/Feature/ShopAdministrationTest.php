<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryMail;
use App\Mail\OtpMail;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShopAdministrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function platform(): User
    {
        return User::factory()->superAdmin()->create(['is_platform_admin' => true]);
    }

    private function signIn(User $user): static
    {
        return $this->withSession(['auth_version' => $user->fresh()->session_version])->actingAs($user->fresh());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $plan = SubscriptionPlan::factory()->create(['max_users' => 3, 'features_json' => array_fill_keys(PlanEligibility::FEATURES, true)]);

        return ['name' => 'Approved shop', 'slug' => 'approved-shop', 'owner_name' => 'New Owner', 'owner_email' => 'owner@example.test', 'plan_id' => $plan->id, 'ends_at' => null, 'operation_key' => (string) Str::uuid(), 'current_password' => 'password'];
    }

    private function token(): string
    {
        parse_str(parse_url(Mail::sent(AccountRecoveryMail::class)->last()->resetUrl, PHP_URL_FRAGMENT), $fragment);

        return $fragment['token'];
    }

    public function test_platform_provision_is_atomic_pending_and_idempotent_with_disabled_owner(): void
    {
        $actor = $this->platform();
        Mail::fake();
        $data = $this->payload();
        $before = Tenant::query()->count();
        $this->signIn($actor)->post('/platform/shops', $data)->assertRedirect();
        $shop = Tenant::query()->where('slug', $data['slug'])->sole();
        $owner = User::query()->where('email', $data['owner_email'])->sole();
        $this->assertSame('pending', $shop->status);
        $this->assertFalse($owner->is_active);
        $this->assertFalse($owner->is_platform_admin);
        $this->assertSame('owner', $owner->role);
        $this->assertSame($shop->id, $owner->tenant_id);
        $this->assertSame(3, $shop->plan_snapshot_json['max_users']);
        $this->assertNotSame($this->token(), DB::table('account_links')->where('purpose', 'invite')->value('token_hash'));
        $this->signIn($actor)->post('/platform/shops', $data)->assertRedirect();
        $this->assertSame($before + 1, Tenant::query()->count());
        $this->assertDatabaseCount('staff_invitations', 1);
        Mail::assertSent(AccountRecoveryMail::class, 1);
        $this->signIn($actor)->postJson('/platform/shops', [...$data, 'name' => 'Different'])->assertConflict();
        $this->get('/platform/shops/'.$shop->id)->assertInertia(fn (Assert $page) => $page->component('Platform/ShopDetail')->where('shop.status', 'pending')->missing('owners.0.password')->where('invitation.delivery', 'sent'));
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_onboarding_owner_verification_activation_and_staff_quota_end_to_end(): void
    {
        $platform = $this->platform();
        Mail::fake();
        $data = $this->payload();
        $shop = app(ShopAdministration::class)->provision($platform, $data);
        $owner = User::query()->where('email', $data['owner_email'])->sole();
        $this->assertTrue(app(AccountLinks::class)->consumeInvitation($owner->email, $this->token(), 'Owner-Password-123'));
        $this->assertTrue($owner->fresh()->is_active);
        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
        $this->signIn($owner)->get('/shop')->assertRedirect('/account/verify-email');
        $this->signIn($platform)->postJson('/platform/shops/'.$shop->id.'/status', ['status' => 'active', 'current_password' => 'password'])->assertConflict();
        $this->signIn($owner)->post('/account/verification-code')->assertRedirect();
        $code = Mail::sent(OtpMail::class)->last()->plainCode;
        $this->post('/account/verify-email', compact('code'))->assertRedirect('/account');
        $this->get('/shop')->assertForbidden();
        $this->signIn($platform)->post('/platform/shops/'.$shop->id.'/status', ['status' => 'active', 'current_password' => 'password'])->assertRedirect();
        $this->signIn($owner)->get('/shop')->assertInertia(fn (Assert $page) => $page->component('Shop/Home')->where('shop.name', 'Approved shop'));
        $this->patch('/shop/settings', ['name' => 'Published shop', 'description' => 'Public description', 'is_public_in_directory' => true])->assertRedirect('/shop/settings');
        $this->assertSame('Published shop', $shop->fresh()->name);
        foreach (['cashier', 'storekeeper'] as $role) {
            $this->post('/shop/staff', ['name' => ucfirst($role), 'email' => $role.'@example.test', 'role' => $role, 'current_password' => 'Owner-Password-123'])->assertRedirect('/shop/staff');
            $staff = User::query()->where('email', $role.'@example.test')->sole();
            $this->assertFalse($staff->is_active);
            $this->assertTrue(app(AccountLinks::class)->consumeInvitation($staff->email, $this->token(), 'Staff-Password-123'));
        }
        $this->postJson('/shop/staff', ['name' => 'Extra', 'email' => 'extra@example.test', 'role' => 'cashier', 'current_password' => 'Owner-Password-123'])->assertConflict();
        $this->assertDatabaseMissing('users', ['email' => 'extra@example.test']);
        $this->get('/shop/staff')->assertInertia(fn (Assert $page) => $page->component('Shop/Staff')->where('capacity.used', 3)->where('capacity.limit', 3));
        $this->assertGreaterThanOrEqual(7, DB::table('administration_events')->where('tenant_id', $shop->id)->count());
    }

    public function test_platform_search_filters_paginate_verified_owners_and_expired_plans_without_private_records(): void
    {
        $platform = $this->platform();
        $shop = Tenant::factory()->create(['name' => 'Buna 100% Corner', 'assignment_ends_at' => now()->subMinute()]);
        User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $peers = Tenant::factory()->count(21)->create(['name' => 'Buna 100 Corner', 'status' => 'pending']);
        $this->signIn($platform)->get('/platform/shops?q=100%25&readiness=owner_verified')->assertInertia(fn (Assert $page) => $page
            ->has('shops.data', 1)->where('shops.data.0.id', $shop->id)->where('shops.data.0.plan_state', 'expired')
            ->where('shops.data.0.owner_ready', true)->missing('shops.data.0.email')->missing('shops.data.0.plan_snapshot_json'));
        $this->get('/platform/shops?readiness=expired_plan')->assertInertia(fn (Assert $page) => $page->has('shops.data', 1));
        $this->get('/platform/shops?q=Buna&status=pending&readiness=awaiting_owner&page=2')->assertInertia(fn (Assert $page) => $page
            ->has('shops.data', 1)->where('shops.data.0.id', $peers->last()->id)->where('shops.data.0.owner_ready', false)
            ->where('shops.prev_page_url', fn (string $url): bool => str_contains($url, 'readiness=awaiting_owner') && str_contains($url, 'q=Buna')));
        $this->signIn(User::factory()->owner()->create(['tenant_id' => $shop->id]))->get('/platform/shops')->assertForbidden();
    }

    public function test_checklist_distinguishes_failed_delivery_expiry_and_accepted_verified_ownership(): void
    {
        Mail::fake();
        $this->signIn($this->platform())->post('/platform/shops', $this->payload())->assertRedirect();
        $shop = Tenant::query()->where('slug', 'approved-shop')->sole();
        $owner = User::query()->where('tenant_id', $shop->id)->sole();
        $detail = '/platform/shops/'.$shop->id;
        DB::table('account_links')->where('user_id', $owner->id)->update(['delivery_status' => 'failed']);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('invitation.delivery', 'failed')
            ->where('invitation.can_resend', true)->where('readiness.owner', false)->where('readiness.plan', true));
        $this->travel(61)->minutes();
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('invitation.expired', true));
        DB::table('staff_invitations')->where('user_id', $owner->id)->update(['status' => 'accepted', 'accepted_at' => now()]);
        $owner->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('invitation.status', 'accepted')
            ->where('invitation.delivery', null)->where('invitation.can_resend', false)->where('readiness.owner', true));
    }

    public function test_invalid_plan_and_existing_owner_do_not_leave_partial_shops(): void
    {
        $actor = $this->platform();
        $data = $this->payload();
        Mail::fake();
        SubscriptionPlan::query()->whereKey($data['plan_id'])->update(['is_active' => false]);
        $before = Tenant::query()->count();
        $this->signIn($actor)->postJson('/platform/shops', $data)->assertConflict();
        $this->assertSame($before, Tenant::query()->count());
        $this->assertDatabaseCount('shop_provisionings', 0);
        $this->assertDatabaseMissing('users', ['email' => $data['owner_email']]);
        Mail::assertNothingSent();
    }

    public function test_staff_changes_revoke_sessions_and_reject_platform_assignment_or_cross_tenant_binding(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $staff = User::factory()->create(['tenant_id' => $shop->id]);
        $other = User::factory()->create();
        DB::table('staff_invitations')->insert(['tenant_id' => $shop->id, 'user_id' => $staff->id, 'created_by' => $owner->id, 'email' => $staff->email, 'role' => $staff->role, 'status' => 'accepted', 'expires_at' => now()->addHour(), 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $body = ['name' => 'Updated', 'role' => 'manager', 'is_active' => true, 'current_password' => 'password'];
        $this->signIn($owner)->patch('/shop/staff/'.$staff->id, $body)->assertRedirect();
        $this->assertSame('manager', $staff->fresh()->role);
        $this->assertSame(2, $staff->fresh()->session_version);
        $this->withSession(['auth_version' => 1])->actingAs($staff)->getJson('/shop')->assertUnauthorized();
        $this->signIn($owner)->patchJson('/shop/staff/'.$other->id, $body)->assertNotFound();
        $this->patchJson('/shop/staff/'.$staff->id, [...$body, 'role' => 'super_admin'])->assertUnprocessable();
        $this->patchJson('/shop/staff/'.$staff->id, [...$body, 'tenant_id' => $other->tenant_id])->assertForbidden();
    }

    public function test_last_owner_and_self_role_escalation_are_rejected(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $this->signIn($owner)->patchJson('/shop/staff/'.$owner->id, ['name' => $owner->name, 'role' => 'owner', 'is_active' => false, 'current_password' => 'password'])->assertConflict();
        $this->patchJson('/shop/staff/'.$owner->id, ['name' => $owner->name, 'role' => 'manager', 'is_active' => true, 'current_password' => 'password'])->assertForbidden();
        $this->assertTrue($owner->fresh()->is_active);
        $this->assertSame('owner', $owner->fresh()->role);
    }

    public function test_settings_allowlist_and_current_password_protect_sensitive_changes(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $this->signIn($owner)->patchJson('/shop/settings', ['name' => 'Unsafe', 'plan_id' => 999, 'status' => 'active', 'tax_rate' => 99])->assertUnprocessable();
        $this->assertNotSame('Unsafe', $shop->fresh()->name);
        $this->postJson('/shop/staff', ['name' => 'Cashier', 'email' => 'new@example.test', 'role' => 'cashier', 'current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_plan_downgrade_preserves_accounts_and_blocks_growth_without_replacing_snapshot_from_catalog_edits(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        User::factory()->create(['tenant_id' => $shop->id]);
        $platform = $this->platform();
        $plan = SubscriptionPlan::factory()->create(['max_users' => 1]);
        $this->signIn($platform)->post('/platform/shops/'.$shop->id.'/plan', ['plan_id' => $plan->id, 'current_password' => 'password'])->assertRedirect();
        $this->assertSame(2, User::query()->where('tenant_id', $shop->id)->where('is_active', true)->count());
        $plan->update(['max_users' => 100]);
        $this->assertSame(1, $shop->fresh()->plan_snapshot_json['max_users']);
        $this->signIn($owner)->postJson('/shop/staff', ['name' => 'Denied', 'email' => 'over@example.test', 'role' => 'cashier', 'current_password' => 'password'])->assertConflict();
        $this->assertDatabaseMissing('users', ['email' => 'over@example.test']);
    }

    public function test_manager_staff_view_has_no_privilege_controls_or_plan_assignment_details(): void
    {
        $shop = Tenant::factory()->create();
        $manager = User::factory()->create(['tenant_id' => $shop->id, 'role' => 'manager']);
        $this->signIn($manager)->get('/shop/staff')->assertInertia(fn (Assert $page) => $page->component('Shop/Staff')->where('capacity', null)->where('canManage', false)->where('canRestrict', false)->missing('staff.data.0.password')->missing('staff.data.0.permissions_json')->missing('staff.data.0.denied'));
        $this->get('/shop/settings')->assertForbidden();
    }

    public function test_deny_restrictions_revoke_staff_session_and_cannot_be_turned_into_platform_grants(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $staff = User::factory()->create(['tenant_id' => $shop->id]);
        $data = ['name' => $staff->name, 'role' => 'cashier', 'is_active' => true, 'denied' => ['sales.create'], 'current_password' => 'password'];
        $this->signIn($owner)->patch('/shop/staff/'.$staff->id, $data)->assertRedirect();
        $this->assertSame(['schema_version' => 1, 'denied' => ['sales.create']], $staff->fresh()->permissions_json);
        $this->withinTenant($shop, fn () => $this->assertFalse(Gate::forUser($staff)->allows('sales.create')));
        $this->withSession(['auth_version' => 1])->actingAs($staff)->getJson('/shop')->assertUnauthorized();
        $this->signIn($owner)->patchJson('/shop/staff/'.$staff->id, [...$data, 'denied' => ['platform.tenants.manage']])->assertUnprocessable();
    }

    public function test_administration_write_throttle_blocks_repeated_invalid_invitation_requests(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $this->signIn($owner);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson('/shop/staff', ['current_password' => 'password'])->assertUnprocessable();
        }
        $this->postJson('/shop/staff', ['current_password' => 'password'])->assertTooManyRequests();
        $this->assertDatabaseCount('staff_invitations', 0);
    }
}
