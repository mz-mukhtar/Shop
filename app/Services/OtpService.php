<?php

namespace App\Services;

use App\Mail\OtpMail;
use App\Models\OtpCode;
use App\Models\User;
use App\OtpPurpose;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use LogicException;
use Throwable;

class OtpService
{
    /** @return array{ok: true, message: string} */
    public function generate(string $target, OtpPurpose $purpose = OtpPurpose::VerifyEmail, ?User $user = null): array
    {
        $target = $this->target($target, $purpose);
        $settings = $this->settings();
        $delivery = DB::transaction(function () use ($target, $purpose, $user, $settings): ?array {
            $this->reserveSend($target, $purpose, $settings);
            $account = $this->account($target);
            if (! $account || $account->email_verified_at !== null || ($user !== null && $account->id !== $user->id)) {
                return null;
            }
            $previous = OtpCode::query()->where('delivery_status', 'sent')->where('target_email_or_phone', $target)->where('purpose', $purpose->value)->latest('id')->first();
            do {
                $code = $this->newCode();
            } while ($previous && Hash::check($code, $previous->code));
            OtpCode::query()->where('target_email_or_phone', $target)->where('purpose', $purpose->value)
                ->whereNull('verified_at')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            $challenge = OtpCode::create([
                'user_id' => $account->id, 'target_email_or_phone' => $target, 'purpose' => $purpose->value,
                'code' => Hash::make($code), 'expires_at' => now()->addMinutes($settings['ttl_minutes']),
                'attempts' => 0, 'delivery_status' => 'pending',
            ]);

            return [$challenge, $code, $account->email];
        }, 3);

        if ($delivery !== null) {
            DB::afterCommit(function () use ($delivery): void {
                [$challenge, $plainCode, $email] = $delivery;
                $status = 'failed';
                try {
                    if ($this->canDeliver()) {
                        Mail::to($email)->send(new OtpMail($challenge, $plainCode));
                        $status = 'sent';
                    }
                } catch (Throwable $exception) {
                    Log::warning('Verification delivery failed.', ['exception_class' => $exception::class]);
                }
                OtpCode::query()->whereKey($challenge->id)->where('code', $challenge->code)
                    ->whereNull('invalidated_at')->whereNull('verified_at')->update([
                        'delivery_status' => $status, 'sent_at' => $status === 'sent' ? now() : null,
                    ]);
            });
        }

        return ['ok' => true, 'message' => 'If the account is eligible, a verification email will be sent.'];
    }

    public function sendToAccount(User $user): bool
    {
        $this->generate($user->email, OtpPurpose::VerifyEmail, $user);

        return OtpCode::query()->where('user_id', $user->id)->where('purpose', OtpPurpose::VerifyEmail->value)
            ->whereNull('invalidated_at')->latest('id')->value('delivery_status') !== 'failed';
    }

    public function verify(string $target, string $submittedCode, OtpPurpose $purpose = OtpPurpose::VerifyEmail, ?User $user = null): bool
    {
        $target = $this->target($target, $purpose);
        Validator::make(['code' => $submittedCode], ['code' => ['required', 'regex:/\A[0-9]{6}\z/']])->validate();
        $settings = $this->settings();

        return DB::transaction(function () use ($target, $submittedCode, $purpose, $user, $settings): bool {
            DB::table('otp_send_budgets')->where('key', $this->budgetKey($target, $purpose))->lockForUpdate()->first();
            $account = $this->account($target);
            if (! $account || $account->email_verified_at !== null || ($user !== null && $account->id !== $user->id)) {
                return false;
            }
            $challenge = OtpCode::query()->where('target_email_or_phone', $target)->where('purpose', $purpose->value)
                ->latest('id')->lockForUpdate()->first();
            if (! $challenge || (int) $challenge->user_id !== (int) $account->id
                || $challenge->delivery_status !== 'sent' || $challenge->invalidated_at !== null || $challenge->verified_at !== null
                || now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= $settings['max_attempts']) {
                return false;
            }
            if (! Hash::check($submittedCode, $challenge->code)) {
                $challenge->attempts++;
                $challenge->save();

                return false;
            }
            $challenge->verified_at = now();
            $challenge->save();
            $account->forceFill(['email_verified_at' => now(), 'is_otp_verified' => true])->save();

            return true;
        }, 3);
    }

    protected function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function target(string $target, OtpPurpose $purpose): string
    {
        $normalized = strtolower(trim($target));
        Validator::make(['target' => $normalized, 'purpose' => $purpose->value], [
            'target' => ['required', 'string', 'email:filter', 'max:254'], 'purpose' => ['in:verify_email'],
        ])->validate();

        return $normalized;
    }

    private function account(string $target): ?User
    {
        $accounts = User::query()->whereRaw('LOWER(email) = ?', [$target])->orderBy('id')->limit(2)->lockForUpdate()->get();
        $account = $accounts->count() === 1 ? $accounts->first() : null;
        if ($account && array_key_exists('is_active', $account->getAttributes()) && ! $account->is_active) {
            return null;
        }

        return $account;
    }

    /** @param array<string, int> $settings */
    private function reserveSend(string $target, OtpPurpose $purpose, array $settings): void
    {
        $key = $this->budgetKey($target, $purpose);
        DB::table('otp_send_budgets')->insertOrIgnore([
            'key' => $key, 'send_timestamps' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $budget = DB::table('otp_send_budgets')->where('key', $key)->lockForUpdate()->first();
        $now = now()->getTimestamp();
        $history = array_values(array_filter(json_decode($budget->send_timestamps, true, flags: JSON_THROW_ON_ERROR), fn (int $time): bool => $time > $now - 86400));
        $recent = array_values(array_filter($history, fn (int $time): bool => $time > $now - $settings['send_window_seconds']));
        $retry = 0;
        if ($history !== []) {
            $retry = max(0, end($history) + $settings['resend_cooldown_seconds'] - $now);
        }
        if (count($recent) >= $settings['max_per_target_per_window']) {
            $retry = max($retry, $recent[count($recent) - $settings['max_per_target_per_window']] + $settings['send_window_seconds'] - $now);
        }
        if (count($history) >= $settings['max_per_target_per_day']) {
            $retry = max($retry, $history[count($history) - $settings['max_per_target_per_day']] + 86400 - $now);
        }
        if ($retry > 0) {
            throw new ThrottleRequestsException('Too many verification requests.', headers: ['Retry-After' => (string) $retry]);
        }
        $history[] = $now;
        DB::table('otp_send_budgets')->where('key', $key)->update([
            'send_timestamps' => json_encode($history, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    private function budgetKey(string $target, OtpPurpose $purpose): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new LogicException('OTP budgets require an application key.');
        }

        return hash_hmac('sha256', $purpose->value."\0".$target, $key);
    }

    /** @return array<string, int> */
    private function settings(): array
    {
        $settings = [];
        foreach (['ttl_minutes', 'max_attempts', 'resend_cooldown_seconds', 'send_window_seconds', 'max_per_target_per_window', 'max_per_target_per_day'] as $name) {
            $settings[$name] = (int) config('ethionext.otp.'.$name);
        }
        if ($settings['ttl_minutes'] < 1 || $settings['ttl_minutes'] > 60 || $settings['max_attempts'] < 1 || $settings['max_attempts'] > 255
            || $settings['resend_cooldown_seconds'] < 0 || $settings['resend_cooldown_seconds'] > 86400
            || $settings['send_window_seconds'] < 1 || $settings['send_window_seconds'] > 86400
            || $settings['max_per_target_per_window'] < 1 || $settings['max_per_target_per_window'] > $settings['max_per_target_per_day']
            || $settings['max_per_target_per_day'] < 1 || $settings['max_per_target_per_day'] > 1000) {
            throw new LogicException('Invalid OTP security limits.');
        }

        return $settings;
    }

    private function canDeliver(): bool
    {
        if (config('ethionext.otp.delivery') !== 'email') {
            return false;
        }
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return in_array($transport, ['smtp', 'sendmail', 'ses', 'postmark', 'resend'], true)
            || ($transport === 'array' && app()->environment('testing'));
    }
}
