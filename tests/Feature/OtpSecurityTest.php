<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\OtpCode;
use App\Models\User;
use App\OtpPurpose;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\DevTools\DevTools;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OtpSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ethionext.otp.delivery' => 'email']);
    }

    private function issue(User $user): string
    {
        app(OtpService::class)->generate($user->email);

        return Mail::sent(OtpMail::class)->last()->plainCode;
    }

    public function test_generate_stores_only_a_hash_and_returns_the_same_generic_response_for_unknown_accounts(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $body = ['target' => strtoupper($user->email), 'purpose' => 'verify_email'];
        $known = $this->postJson('/otp/send', $body)->assertAccepted();
        $unknown = $this->postJson('/otp/send', ['target' => 'unknown@example.test', 'purpose' => 'verify_email'])->assertAccepted();
        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame(['ok', 'message'], array_keys($known->json()));
        Mail::assertSent(OtpMail::class, 1);
        $code = Mail::sent(OtpMail::class)->last()->plainCode;
        $challenge = OtpCode::query()->sole();
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $code);
        $this->assertTrue(Hash::check($code, $challenge->code));
        $this->assertNotSame($code, $challenge->code);
        $this->assertSame('sent', $challenge->delivery_status);
        $this->assertSame(strtolower($user->email), $challenge->target_email_or_phone);
        $this->assertArrayNotHasKey('code', $challenge->toArray());
        $this->assertStringNotContainsString($code, $known->getContent());
        $this->assertDatabaseCount('otp_codes', 1);
        $this->assertDatabaseCount('otp_send_budgets', 2);
    }

    public function test_leading_zero_code_verifies_once_and_does_not_log_in_or_reset_password(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();
        $hash = $user->password;
        Mail::fake();
        $service = new class extends OtpService
        {
            protected function newCode(): string
            {
                return '000123';
            }
        };
        $this->app->instance(OtpService::class, $service);
        $this->postJson('/otp/send', ['target' => $user->email, 'purpose' => 'verify_email'])->assertAccepted();
        $payload = ['target' => $user->email, 'purpose' => 'verify_email', 'code' => '000123'];

        $this->postJson('/otp/verify', $payload)->assertExactJson(['ok' => true, 'message' => 'Email verified.']);
        $this->postJson('/otp/verify', $payload)->assertUnprocessable()->assertJson(['ok' => false]);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame(now()->toDateTimeString(), $user->fresh()->email_verified_at->toDateTimeString());
        $this->assertTrue($user->fresh()->is_otp_verified);
        $this->assertNotNull(OtpCode::query()->sole()->verified_at);
        $this->assertGuest();
    }

    public function test_expiration_and_configured_ttl_have_an_exact_boundary(): void
    {
        $this->freezeTime();
        config(['ethionext.otp.ttl_minutes' => 2]);
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $code = $this->issue($user);
        $this->assertSame(now()->addMinutes(2)->toDateTimeString(), OtpCode::query()->sole()->expires_at->toDateTimeString());
        $this->travel(2)->minutes();
        $this->assertFalse(app(OtpService::class)->verify($user->email, $code));
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_configured_attempts_commit_across_http_failures_and_block_the_correct_code(): void
    {
        config(['ethionext.otp.max_attempts' => 2]);
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $good = $this->issue($user);
        $bad = $good === '000000' ? '111111' : '000000';
        $payload = ['target' => $user->email, 'purpose' => 'verify_email', 'code' => $bad];
        $this->postJson('/otp/verify', $payload)->assertUnprocessable();
        $this->postJson('/otp/verify', $payload)->assertUnprocessable();
        $payload['code'] = $good;
        $this->postJson('/otp/verify', $payload)->assertUnprocessable()->assertJson(['ok' => false]);
        $this->assertSame(2, OtpCode::query()->sole()->attempts);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_wrong_target_account_and_purpose_cannot_consume_a_challenge(): void
    {
        $a = User::factory()->unverified()->create();
        $b = User::factory()->unverified()->create();
        Mail::fake();
        $code = $this->issue($a);
        $service = app(OtpService::class);
        $this->assertFalse($service->verify($b->email, $code));
        $this->assertFalse($service->verify($a->email, $code, user: $b));
        $this->postJson('/otp/verify', ['target' => $a->email, 'purpose' => 'reset_password', 'code' => $code])->assertJsonValidationErrors('purpose');
        $this->assertNull(OtpCode::query()->sole()->verified_at);
        $this->assertNull($a->fresh()->email_verified_at);
        $this->assertNull($b->fresh()->email_verified_at);
        $this->assertTrue($service->verify($a->email, $code));
    }

    public function test_changed_account_email_and_forged_account_binding_are_not_verifiable(): void
    {
        $a = User::factory()->unverified()->create();
        $b = User::factory()->unverified()->create();
        Mail::fake();
        $code = $this->issue($a);
        OtpCode::query()->sole()->forceFill(['user_id' => $b->id])->save();
        $this->assertFalse(app(OtpService::class)->verify($a->email, $code));
        $a->email = 'changed@example.test';
        $a->save();
        $this->assertFalse(app(OtpService::class)->verify($a->email, $code));
        $this->assertNull($a->fresh()->email_verified_at);
    }

    public function test_cooldown_uses_normalized_target_and_returns_retry_after(): void
    {
        $this->freezeTime();
        config(['ethionext.otp.resend_cooldown_seconds' => 30]);
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $first = $this->issue($user);
        $body = ['target' => ' '.strtoupper($user->email).' ', 'purpose' => 'verify_email'];
        $this->postJson('/otp/send', $body)->assertTooManyRequests()->assertHeader('Retry-After', '30');
        $this->travel(30)->seconds();
        $this->postJson('/otp/send', $body)->assertAccepted();
        Mail::assertSent(OtpMail::class, 2);
        $current = Mail::sent(OtpMail::class)->last()->plainCode;
        $this->assertNotSame($first, $current);
        $this->assertFalse(app(OtpService::class)->verify($user->email, $first));
        $this->assertTrue(app(OtpService::class)->verify($user->email, $current));
    }

    public function test_rolling_window_and_24_hour_quota_survive_resends_and_expiration(): void
    {
        $this->freezeTime();
        config(['ethionext.otp.resend_cooldown_seconds' => 0, 'ethionext.otp.send_window_seconds' => 60,
            'ethionext.otp.max_per_target_per_window' => 2, 'ethionext.otp.max_per_target_per_day' => 3]);
        $user = User::factory()->unverified()->create();
        Mail::fake();
        $this->issue($user);
        $this->issue($user);
        $body = ['target' => $user->email, 'purpose' => 'verify_email'];
        $this->postJson('/otp/send', $body)->assertTooManyRequests()->assertHeader('Retry-After', '60');
        $this->travel(60)->seconds();
        $this->postJson('/otp/send', $body)->assertAccepted();
        $this->postJson('/otp/send', $body)->assertTooManyRequests();
        $this->travel(1)->days();
        $this->postJson('/otp/send', $body)->assertAccepted();
        Mail::assertSent(OtpMail::class, 4);
    }

    public function test_unknown_targets_have_durable_send_budgets_too(): void
    {
        $this->freezeTime();
        Mail::fake();
        $body = ['target' => 'unknown@example.test', 'purpose' => 'verify_email'];
        $this->postJson('/otp/send', $body)->assertAccepted();
        $this->postJson('/otp/send', $body)->assertTooManyRequests();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_codes', 0);
        $this->assertDatabaseCount('otp_send_budgets', 1);
    }

    #[TestWith(['send'])]
    #[TestWith(['verify'])]
    public function test_endpoint_ip_throttles_are_configurable(string $action): void
    {
        config(['ethionext.otp.'.$action.'_per_ip_per_ten_minutes' => 2]);
        $payload = ['target' => 'unknown@example.test', 'purpose' => 'verify_email', 'code' => '000123'];
        $this->postJson('/otp/'.$action, $payload);
        $payload['target'] = 'other@example.test';
        $this->postJson('/otp/'.$action, $payload);
        $payload['target'] = 'third@example.test';
        $this->postJson('/otp/'.$action, $payload)->assertTooManyRequests();
    }

    public function test_delivery_failure_is_not_verifiable_or_logged_with_private_details(): void
    {
        $user = User::factory()->unverified()->create();
        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('private transport credentials'));
        app(OtpService::class)->generate($user->email);
        $challenge = OtpCode::query()->sole();
        $this->assertSame('failed', $challenge->delivery_status);
        $this->assertFalse(app(OtpService::class)->verify($user->email, '000000'));
        Log::shouldHaveReceived('warning')->once()->with('Verification delivery failed.', ['exception_class' => \RuntimeException::class]);
        $this->postJson('/otp/send', ['target' => $user->email, 'purpose' => 'verify_email'])->assertTooManyRequests();
    }

    public function test_pending_invalidated_and_unsafe_log_delivery_cannot_verify(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();
        config(['mail.default' => 'log']);
        app(OtpService::class)->generate($user->email);
        Mail::assertNothingSent();
        $challenge = OtpCode::query()->sole();
        $this->assertSame('failed', $challenge->delivery_status);
        foreach (['pending', 'failed'] as $state) {
            $challenge->forceFill(['code' => Hash::make('000123'), 'delivery_status' => $state])->save();
            $this->assertFalse(app(OtpService::class)->verify($user->email, '000123'));
        }
        $challenge->forceFill(['delivery_status' => 'sent', 'invalidated_at' => now()])->save();
        $this->assertFalse(app(OtpService::class)->verify($user->email, '000123'));
    }

    public function test_a_late_delivery_update_cannot_revive_a_replaced_challenge(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andReturnUsing(function () use ($user): void {
            $old = OtpCode::query()->sole();
            $old->forceFill(['invalidated_at' => now()])->save();
            OtpCode::factory()->create(['user_id' => $user->id, 'target_email_or_phone' => $user->email, 'delivery_status' => 'pending']);
        });
        app(OtpService::class)->generate($user->email);
        $this->assertNotNull(OtpCode::query()->oldest('id')->first()->invalidated_at);
        $this->assertSame('pending', OtpCode::query()->latest('id')->first()->delivery_status);
    }

    public function test_otp_requests_are_excluded_even_when_inertia_devtools_recording_is_enabled(): void
    {
        config(['inertia.devtools.enabled' => true]);
        $this->assertTrue(DevTools::enabledForRequest(Request::create('/')));
        $this->assertFalse(DevTools::enabledForRequest(Request::create('/otp/send', 'POST')));
        $this->assertFalse(DevTools::enabledForRequest(Request::create('/otp/verify', 'POST', ['code' => '000123'])));
    }

    public function test_email_renders_a_positive_configured_expiration(): void
    {
        $this->freezeTime();
        $challenge = OtpCode::factory()->create(['expires_at' => now()->addMinutes(2)]);
        $mail = new OtpMail($challenge, '000123');
        $mail->assertSeeInHtml('2 minutes');
        $mail->assertSeeInHtml('000123');
    }

    public function test_mail_waits_for_outer_commit_and_is_not_sent_after_rollback(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();
        DB::beginTransaction();
        app(OtpService::class)->generate($user->email);
        Mail::assertNothingSent();
        DB::rollBack();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_codes', 0);
        $this->assertDatabaseCount('otp_send_budgets', 0);
        DB::beginTransaction();
        app(OtpService::class)->generate($user->email);
        Mail::assertNothingSent();
        DB::commit();
        Mail::assertSent(OtpMail::class, 1);
        $this->assertSame('sent', OtpCode::query()->sole()->delivery_status);
    }

    #[TestWith(['reset_password'])]
    #[TestWith(['recover_email'])]
    public function test_recovery_purposes_are_rejected_at_http_and_service_boundaries(string $purpose): void
    {
        $this->postJson('/otp/send', ['target' => 'account@example.test', 'purpose' => $purpose])->assertJsonValidationErrors('purpose');
        $this->expectException(ValidationException::class);
        app(OtpService::class)->generate('account@example.test', OtpPurpose::from($purpose));
    }

    #[TestWith(['0911111111'])]
    #[TestWith(['not-an-email'])]
    public function test_phone_or_invalid_target_is_not_email_proof(string $target): void
    {
        $this->postJson('/otp/send', ['target' => $target, 'purpose' => 'verify_email'])->assertJsonValidationErrors('target');
        $this->assertDatabaseCount('otp_codes', 0);
    }

    public function test_non_digits_do_not_enter_the_verification_algorithm_or_flash_codes(): void
    {
        $this->postJson('/otp/verify', ['target' => 'account@example.test', 'purpose' => 'verify_email', 'code' => 'abcdef'])->assertJsonValidationErrors('code');
        $this->from('/')->post('/otp/verify', ['target' => '', 'purpose' => 'verify_email', 'code' => '123456'])->assertRedirect('/');
        $this->assertNull(session()->getOldInput('code'));
    }
}
