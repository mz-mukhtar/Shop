<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_rotates_session_and_exposes_only_safe_own_account_fields(): void
    {
        $user = User::factory()->create();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
        $id = session()->getId();
        $this->withSession(['url.intended' => 'https://attacker.invalid'])->post('/login', ['email' => ' '.strtoupper($user->email).' ', 'password' => 'password', 'role' => 'super_admin', 'tenant_id' => 999])->assertRedirect('/account');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($id, session()->getId());
        $this->assertSame(1, session('auth_version'));
        $this->assertNotNull($user->fresh()->last_login_at);
        $response = $this->get('/account')->assertInertia(fn (Assert $page) => $page->component('Auth/Account')->has('account', 3)->where('account.email', $user->email)->where('account.verified', true)->missing('account.password')->missing('account.tenant_id')->missing('account.permissions_json'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNull(app(TenantContext::class)->get());
        $this->assertSame('cashier', $user->fresh()->role);
    }

    public function test_invalid_unknown_and_disabled_accounts_receive_the_same_credentials_error(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        foreach ([[$user->email, 'password'], ['missing@example.test', 'password'], [$user->email, 'incorrect']] as [$email, $password]) {
            $this->post('/login', compact('email', 'password'))->assertSessionHasErrors(['email' => 'authui.invalid_credentials']);
            $this->assertGuest();
        }
    }

    public function test_login_subject_limit_survives_email_casing_and_blocks_correct_password_until_timeout(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'authui.throttled']);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/account');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_ip_limit_and_input_validation_apply_before_authentication(): void
    {
        $this->postJson('/login', ['email' => ['invalid'], 'password' => []])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/login', ['email' => "missing{$i}@example.test", 'password' => 'wrong']);
        }
        $this->postJson('/login', ['email' => 'another@example.test', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_logout_invalidates_authentication_and_session_data(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $id = session()->getId();
        $csrf = session()->token();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->assertNull(session('auth_version'));
        $this->assertNotSame($id, session()->getId());
        $this->assertNotSame($csrf, session()->token());
        $this->get('/account')->assertRedirect('/login');
    }

    #[TestWith(['is_active', false])]
    #[TestWith(['session_version', 2])]
    #[TestWith(['role', 'manager'])]
    #[TestWith(['permissions_json', ['schema_version' => 1, 'denied' => ['catalog.view']]])]
    public function test_changed_account_authority_revokes_an_existing_session(string $field, mixed $value): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $user->forceFill([$field => $value])->save();
        $this->get('/account')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_session_without_version_is_rejected_even_with_an_authenticated_guard(): void
    {
        $this->actingAs(User::factory()->create())->get('/account')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_unverified_account_can_only_complete_its_own_verification(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        Mail::fake();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/account/verify-email');
        $this->get('/account')->assertRedirect('/account/verify-email');
        $this->get('/account/verify-email')->assertInertia(fn (Assert $page) => $page->component('Auth/VerifyEmail')->where('account.email', $user->email));
        $this->withSession(['_previous' => ['url' => route('login')]])->post('/account/verification-code', ['target' => $other->email, 'user_id' => $other->id])->assertRedirect('/account/verify-email');
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail): bool => $mail->hasTo($user->email));
        $code = Mail::sent(OtpMail::class)->last()->plainCode;
        $this->post('/account/verify-email', ['code' => $code, 'target' => $other->email])->assertRedirect('/account');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
        $this->get('/account')->assertOk();
    }

    public function test_laravel_verification_contract_uses_the_existing_otp_delivery_only(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $user->sendEmailVerificationNotification();
        Mail::assertSent(OtpMail::class, 1);
        $this->assertDatabaseHas('otp_codes', ['user_id' => $user->id, 'purpose' => 'verify_email', 'delivery_status' => 'sent']);
    }

    public function test_account_verification_wrong_code_and_cooldown_display_errors_without_flashing_secrets(): void
    {
        $user = User::factory()->unverified()->create();
        $this->withSession(['auth_version' => 1])->actingAs($user);
        Mail::fake();
        $this->post('/account/verification-code')->assertRedirect();
        $this->post('/account/verification-code')->assertSessionHasErrors(['code' => 'authui.throttled']);
        $this->post('/account/verify-email', ['code' => 'bad'])->assertRedirect('/account/verify-email')->assertSessionHasErrors(['code' => 'authui.invalid_code']);
        $this->assertArrayNotHasKey('code', session()->getOldInput());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    #[TestWith(['active', 'owner', true])]
    #[TestWith(['denied', 'owner', false])]
    #[TestWith(['unassigned', 'owner', false])]
    #[TestWith(['plan_blocked', 'owner', false])]
    #[TestWith(['expired', 'owner', true])]
    #[TestWith(['expired', 'manager', false])]
    public function test_account_entry_matches_workspace_permission(string $state, string $role, bool $canOpen): void
    {
        $tenant = Tenant::factory()->create();
        if ($state === 'plan_blocked') {
            $tenant->forceFill(['assignment_starts_at' => now()->addDay()])->save();
        }
        if ($state === 'expired') {
            $tenant->forceFill(['assignment_ends_at' => now()->subSecond()])->save();
        }
        $actor = User::factory()->create(['role' => $role, 'tenant_id' => $state === 'unassigned' ? null : $tenant->id,
            'permissions_json' => $state === 'denied' ? ['schema_version' => 1, 'denied' => ['shop.view']] : null]);
        $this->withSession(['auth_version' => 1])->actingAs($actor)->get('/account')->assertInertia(fn (Assert $page) => $page
            ->where('accessStatus', $state === 'denied' ? 'active' : $state)->where('shopUrl', $canOpen ? route('shop.home') : null));
        $this->get('/shop')->assertStatus($canOpen ? 200 : 403);
        if ($state === 'expired') {
            $this->get('/shop/products/create')->assertForbidden();
        }
    }

    #[TestWith(['pending'])]
    #[TestWith(['suspended'])]
    public function test_account_setup_does_not_grant_access_to_inactive_tenants(string $status): void
    {
        $tenant = Tenant::factory()->create(['status' => $status]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/account');
        $this->get('/account')->assertInertia(fn (Assert $page) => $page->where('accessStatus', $status)->where('shopUrl', null));
        Route::middleware(['web', 'auth', 'tenant'])->get('/_test/account-tenant', fn () => response()->json(['tenant' => app(TenantContext::class)->requireId()]));
        $this->get('/_test/account-tenant')->assertForbidden();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_suspended_tenant_cannot_continue_retail_access_using_an_existing_session(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active', 'is_public_in_directory' => false]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        Route::middleware(['web', 'auth', 'tenant'])->get('/_test/account-tenant', fn () => response()->json(['tenant' => app(TenantContext::class)->requireId()]));
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->getJson('/_test/account-tenant')->assertJson(['tenant' => $tenant->id]);
        $tenant->update(['status' => 'suspended']);
        $this->getJson('/_test/account-tenant')->assertForbidden();
        $this->get('/')->assertOk();
    }

    public function test_all_six_roles_remain_denied_unapproved_capabilities_and_global_scope_bypass(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role->value, 'permissions_json' => ['allow' => '*']]);
            foreach (['staff.manage', 'shop.settings.update', 'platform.tenants.manage', 'costs.view', 'sales.create', 'reports.financial', 'unknown'] as $capability) {
                $this->assertFalse(Gate::forUser($user)->allows($capability), $role->value.' '.$capability);
            }
        }
        $this->assertNull(app(TenantContext::class)->get());
        $this->get('/platform/shops')->assertRedirect('/login');
        $this->get('/shop/staff')->assertRedirect('/login');
        $this->get('/invitations/anything')->assertNotFound();
    }

    public function test_guests_and_unverified_users_cannot_open_the_verified_account_page(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->get('/account/verify-email')->assertRedirect('/login');
        $this->withSession(['auth_version' => 1])->actingAs(User::factory()->unverified()->create())->get('/account')->assertRedirect('/account/verify-email');
    }
}
