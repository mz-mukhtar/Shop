<?php

namespace App\Services;

use App\Models\OtpCode;
use App\Models\User;
use App\OtpPurpose;
use App\Mail\OtpMail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OtpService
{
    /**
     * Minutes a generated code stays valid.
     */
    public const TTL_MINUTES = 10;

    /**
     * Maximum verification attempts before a code is invalidated.
     */
    public const MAX_ATTEMPTS = 5;

    /**
     * Generate, persist, and dispatch a new 6-digit OTP.
     *
     * @return array{
     *     code: string,
     *     expires_at: string,
     *     purpose: string,
     *     delivered_via: string,
     *     dev_code: string|null,
     *     masked_target: string
     * }
     */
    public function generate(
        string $target,
        OtpPurpose $purpose = OtpPurpose::VerifyEmail,
        ?User $user = null,
    ): array {
        $this->invalidatePrevious($target, $purpose);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) config('ethionext.otp.ttl_minutes', self::TTL_MINUTES);
        $expiresAt = now()->addMinutes($ttl);

        $otpCode = OtpCode::create([
            'user_id' => $user?->getKey(),
            'target_email_or_phone' => $target,
            'code' => Hash::make($code),
            'purpose' => $purpose->value,
            'expires_at' => $expiresAt,
            'attempts' => 0,
        ]);

        $this->dispatch($otpCode, $code, $target);

        $devCode = $this->isDevMode() ? $code : null;

        return [
            'id' => $otpCode->getKey(),
            'code' => $devCode,
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in_seconds' => $ttl * 60,
            'purpose' => $purpose->value,
            'delivered_via' => $this->isEmail($target) ? 'email' : 'sms',
            'dev_code' => $devCode,
            'masked_target' => $this->maskTarget($target),
        ];
    }

    /**
     * Verify a pending code. Invalidates it on success.
     *
     * @return array{ok: bool, reason?: string, user_id?: int|null, code_id: int}
     */
    public function verify(OtpCode $otpCode, string $submittedCode): array
    {
        if ($otpCode->verified_at !== null) {
            return ['ok' => false, 'reason' => 'already_used', 'code_id' => $otpCode->getKey()];
        }

        if ($otpCode->expires_at->isPast()) {
            return ['ok' => false, 'reason' => 'expired', 'code_id' => $otpCode->getKey()];
        }

        if ($otpCode->attempts >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'reason' => 'too_many_attempts', 'code_id' => $otpCode->getKey()];
        }

        $isValid = Hash::check($submittedCode, $otpCode->code);

        if (! $isValid) {
            $otpCode->increment('attempts');

            return ['ok' => false, 'reason' => 'invalid_code', 'code_id' => $otpCode->getKey()];
        }

        $otpCode->forceFill([
            'verified_at' => now(),
            'expires_at' => now(),
        ])->save();

        return ['ok' => true, 'code_id' => $otpCode->getKey(), 'user_id' => $otpCode->user_id];
    }

    /**
     * Resend convenience wrapper with a fresh code.
     */
    public function resend(OtpCode $previous, ?User $user = null): array
    {
        return $this->generate(
            target: $previous->target_email_or_phone,
            purpose: OtpPurpose::from($previous->purpose),
            user: $user ?? $previous->user,
        );
    }

    /**
     * Expire every outstanding code for a target/purpose pair.
     */
    private function invalidatePrevious(string $target, OtpPurpose $purpose): void
    {
        OtpCode::query()
            ->where('target_email_or_phone', $target)
            ->where('purpose', $purpose->value)
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);
    }

    /**
     * Log or email the code depending on the environment.
     */
    private function dispatch(OtpCode $otpCode, string $plainCode, string $target): void
    {
        $channel = config('ethionext.otp.delivery', 'log');

        if ($channel === 'email' && $this->isEmail($target)) {
            Mail::to($target)->send(new OtpMail($otpCode, $plainCode));

            return;
        }

        $this->logDevOtp($otpCode, $plainCode, $target);
    }

    /**
     * Dev Mode OTP log mirrors the code to storage logs and the API response.
     */
    private function logDevOtp(OtpCode $otpCode, string $plainCode, string $target): void
    {
        if (! $this->isDevMode()) {
            return;
        }

        Log::channel(config('ethionext.otp.log_channel', 'stack'))->info('[DEV OTP] code generated', [
            'target' => $target,
            'masked_target' => $this->maskTarget($target),
            'purpose' => $otpCode->purpose,
            'code' => $plainCode,
            'expires_at' => $otpCode->expires_at->toDateTimeString(),
            'hint' => 'This entry only appears when APP_ENV=local.',
        ]);
    }

    private function isDevMode(): bool
    {
        return app()->environment('local') && (bool) config('ethionext.otp.reveal_in_dev', true);
    }

    private function isEmail(string $target): bool
    {
        return (bool) filter_var($target, FILTER_VALIDATE_EMAIL);
    }

    private function maskTarget(string $target): string
    {
        if ($this->isEmail($target)) {
            [$local, $domain] = explode('@', $target);

            return Str::mask($local, '*', 1).'@'.$domain;
        }

        return Str::mask($target, '*', 3);
    }
}
