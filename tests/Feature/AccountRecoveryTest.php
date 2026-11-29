<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryMail;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function issue(User $user): string
    {
        app(AccountLinks::class)->sendReset($user->email);
        $url = Mail::sent(AccountRecoveryMail::class)->last()->resetUrl;
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $fragment);

        return $fragment['token'];
    }

    public function test_recovery_response_is_generic_for_eligible_unknown_and_disabled_accounts(): void
    {
        Mail::fake();
        $active = User::factory()->create();
        $disabled = User::factory()->create(['is_active' => false]);
        foreach ([$active->email, $disabled->email, 'unknown@example.test'] as $email) {
            $this->from('/forgot-password')->post('/forgot-password', ['email' => strtoupper($email)])->assertRedirect('/forgot-password')->assertSessionHas('status', 'authui.recovery_sent');
        }
        Mail::assertSent(AccountRecoveryMail::class, 1);
        $this->assertDatabaseCount('account_links', 1);
        $this->assertDatabaseCount('account_link_budgets', 3);
    }

    public function test_reset_uses_hash_only_single_use_tokens_revokes_sessions_and_does_not_login(): void
    {
        $user = User::factory()->create();
        $otp = OtpCode::factory()->create(['user_id' => $user->id, 'target_email_or_phone' => $user->email]);
        Mail::fake();
        $token = $this->issue($user);
        $link = DB::table('account_links')->sole();
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertStringNotContainsString($token, json_encode((array) $link));
        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'Changed-Password-123', 'password_confirmation' => 'Changed-Password-123'])->assertRedirect('/login')->assertSessionHas('status', 'authui.password_updated');
        $this->assertGuest();
        $this->assertTrue(Hash::check('Changed-Password-123', $user->fresh()->password));
        $this->assertSame(2, $user->fresh()->session_version);
        $this->assertNotSame($user->remember_token, $user->fresh()->remember_token);
        $this->assertNotNull($otp->fresh()->invalidated_at);
        $this->assertDatabaseCount('account_links', 0);
        $this->assertFalse(app(AccountLinks::class)->consumeReset($user->email, $token, 'Another-Password-123'));
    }

    #[TestWith(['expired'])]
    #[TestWith(['wrong-token'])]
    #[TestWith(['wrong-email'])]
    #[TestWith(['wrong-account'])]
    #[TestWith(['wrong-purpose'])]
    #[TestWith(['disabled'])]
    #[TestWith(['pending-delivery'])]
    #[TestWith(['version-changed'])]
    public function test_rejects_misbound_or_ineligible_recovery_without_changing_credentials(string $case): void
    {
        $user = User::factory()->create();
        Mail::fake();
        $token = $this->issue($user);
        $email = $user->email;
        if ($case === 'expired') {
            DB::table('account_links')->update(['expires_at' => now()]);
        }
        if ($case === 'wrong-token') {
            $token = str_repeat('0', 64);
        }
        if ($case === 'wrong-email') {
            $email = 'other@example.test';
        }
        if ($case === 'wrong-account') {
            $email = User::factory()->create()->email;
        }
        if ($case === 'wrong-purpose') {
            DB::table('account_links')->update(['purpose' => 'invite']);
        }
        if ($case === 'disabled') {
            $user->forceFill(['is_active' => false])->save();
        }
        if ($case === 'pending-delivery') {
            DB::table('account_links')->update(['delivery_status' => 'pending']);
        }
        if ($case === 'version-changed') {
            DB::table('users')->where('id', $user->id)->increment('session_version');
        }
        $hash = $user->fresh()->password;
        $this->assertFalse(app(AccountLinks::class)->consumeReset($email, $token, 'Changed-Password-123'));
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_password_policy_and_secret_redaction_apply_to_http_reset_requests(): void
    {
        $user = User::factory()->create();
        Mail::fake();
        $token = $this->issue($user);
        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'weak', 'password_confirmation' => 'different'])->assertSessionHasErrors(['password' => 'authui.password_rules']);
        foreach (['token', 'password', 'password_confirmation'] as $key) {
            $this->assertArrayNotHasKey($key, session()->getOldInput());
        }
        $this->assertDatabaseCount('account_links', 1);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_cooldown_and_rolling_quota_preserve_current_link_and_return_generic_success(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        Mail::fake();
        $old = $this->issue($user);
        app(AccountLinks::class)->sendReset(strtoupper($user->email));
        Mail::assertSent(AccountRecoveryMail::class, 1);
        $this->assertSame(hash('sha256', $old), DB::table('account_links')->value('token_hash'));
        for ($i = 0; $i < 2; $i++) {
            $this->travel(61)->seconds();
            app(AccountLinks::class)->sendReset($user->email);
        }
        $this->travel(61)->seconds();
        app(AccountLinks::class)->sendReset($user->email);
        Mail::assertSent(AccountRecoveryMail::class, 3);
        $this->assertFalse(app(AccountLinks::class)->consumeReset($user->email, $old, 'Changed-Password-123'));
        $this->travel(901)->seconds();
        app(AccountLinks::class)->sendReset($user->email);
        Mail::assertSent(AccountRecoveryMail::class, 4);
    }

    public function test_failed_delivery_and_log_transport_never_create_usable_links(): void
    {
        $user = User::factory()->create();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('private mail credential'));
        app(AccountLinks::class)->sendReset($user->email);
        $this->assertSame('failed', DB::table('account_links')->value('delivery_status'));
        $this->assertDatabaseCount('account_link_budgets', 1);
    }

    public function test_log_mail_transport_is_rejected_even_in_local_development(): void
    {
        $user = User::factory()->create();
        Mail::fake();
        config(['mail.default' => 'log']);
        app(AccountLinks::class)->sendReset($user->email);
        Mail::assertNothingSent();
        $this->assertSame('failed', DB::table('account_links')->value('delivery_status'));
    }

    public function test_recovery_sends_only_after_outer_transaction_commit_and_never_after_rollback(): void
    {
        $user = User::factory()->create();
        Mail::fake();
        DB::beginTransaction();
        app(AccountLinks::class)->sendReset($user->email);
        Mail::assertNothingSent();
        DB::rollBack();
        $this->assertDatabaseCount('account_links', 0);
        Mail::assertNothingSent();
    }

    public function test_reset_ttl_override_and_mail_url_use_trusted_app_origin_without_query_token(): void
    {
        $this->freezeTime();
        config(['ethionext.accounts.reset_ttl_minutes' => 5, 'app.url' => 'https://shops.example.test']);
        $user = User::factory()->create();
        Mail::fake();
        $token = $this->issue($user);
        $mail = Mail::sent(AccountRecoveryMail::class)->last();
        $this->assertSame(5, $mail->ttlMinutes);
        $this->assertStringStartsWith('https://shops.example.test/reset-password#', $mail->resetUrl);
        $this->assertNull(parse_url($mail->resetUrl, PHP_URL_QUERY));
        config(['app.name' => 'ሸገር Market']);
        $mail->assertSeeInHtml('ሸገር Market');
        $mail->assertSeeInText('ሸገር Market');
        $mail->assertSeeInText($mail->resetUrl, false);
        $this->assertStringContainsString('ሸገር Market', $mail->envelope()->subject);
        $this->travel(5)->minutes();
        $this->assertFalse(app(AccountLinks::class)->consumeReset($user->email, $token, 'Changed-Password-123'));
    }

    public function test_recovery_and_reset_ip_limits_apply_and_forms_resolve_without_secret_props(): void
    {
        $this->get('/forgot-password')->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
        $this->get('/reset-password')->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword')->missing('token')->missing('email'));
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/forgot-password', ['email' => "unknown{$i}@example.test"]);
        }
        $this->postJson('/forgot-password', ['email' => 'another@example.test'])->assertTooManyRequests();
        for ($i = 0; $i < 15; $i++) {
            $this->postJson('/reset-password', []);
        }
        $this->postJson('/reset-password', [])->assertTooManyRequests();
    }

    public function test_email_change_revokes_verification_sessions_and_outstanding_credentials(): void
    {
        $user = User::factory()->create();
        Mail::fake();
        $token = $this->issue($user);
        $user->forceFill(['email' => 'new-address@example.test'])->save();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($user->fresh()->is_otp_verified);
        $this->assertSame(2, $user->fresh()->session_version);
        $this->assertDatabaseCount('account_links', 0);
        $this->assertFalse(app(AccountLinks::class)->consumeReset($user->email, $token, 'Changed-Password-123'));
        Mail::assertSent(AccountRecoveryMail::class, 1);
    }

    public function test_form_validation_uses_explicit_destinations_without_referrer_headers(): void
    {
        $this->withSession(['_previous' => ['url' => route('login')]])->post('/forgot-password', ['email' => 'invalid'])->assertRedirect('/forgot-password')->assertSessionHasErrors(['email' => 'authui.invalid_email']);
        $this->post('/reset-password', [])->assertRedirect('/reset-password')->assertSessionHasErrors(['token', 'password']);
    }

    public function test_reset_revokes_a_session_on_the_next_request_without_automatic_login(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        Mail::fake();
        $token = $this->issue($user);
        $this->assertTrue(app(AccountLinks::class)->consumeReset($user->email, $token, 'Changed-Password-123'));
        $this->get('/account')->assertRedirect('/login');
        $this->assertGuest();
    }
}
