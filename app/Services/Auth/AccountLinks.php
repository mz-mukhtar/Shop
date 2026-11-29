<?php

namespace App\Services\Auth;

use App\Mail\AccountRecoveryMail;
use App\Models\OtpCode;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class AccountLinks
{
    public function sendReset(string $email): void
    {
        $email = strtolower(trim($email));
        $ttl = (int) config('ethionext.accounts.reset_ttl_minutes', 60);
        if ($ttl < 1 || $ttl > 120) {
            throw new LogicException('Invalid recovery expiration.');
        }
        $delivery = DB::transaction(function () use ($email, $ttl): ?array {
            if (! $this->reserveSend($email)) {
                return null;
            }
            $user = $this->account($email);
            if (! $user || ! $user->is_active) {
                return null;
            }
            $token = bin2hex(random_bytes(32));
            $digest = hash('sha256', $token);
            DB::table('account_links')->updateOrInsert(['user_id' => $user->id, 'purpose' => 'reset'], [
                'email' => $email, 'token_hash' => $digest, 'session_version' => $user->session_version,
                'delivery_status' => 'pending', 'expires_at' => now()->addMinutes($ttl), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$user->id, $email, $token, $digest];
        }, 3);
        if ($delivery === null) {
            return;
        }
        $this->deliver($delivery, $ttl, 'reset');
    }

    public function consumeReset(string $email, string $token, string $password): bool
    {
        $email = strtolower(trim($email));
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }

        return DB::transaction(function () use ($email, $token, $password): bool {
            $user = $this->account($email);
            if (! $user || ! $user->is_active || $user->session_version >= 2147483647) {
                return false;
            }
            $link = DB::table('account_links')->where('user_id', $user->id)->where('purpose', 'reset')->lockForUpdate()->first();
            if (! $link || $link->email !== $email || $link->delivery_status !== 'sent'
                || (int) $link->session_version !== $user->session_version || now()->greaterThanOrEqualTo($link->expires_at)
                || ! hash_equals($link->token_hash, hash('sha256', $token))) {
                return false;
            }
            $user->forceFill(['password' => $password, 'session_version' => $user->session_version + 1, 'remember_token' => Str::random(60)])->save();
            DB::table('account_links')->where('user_id', $user->id)->delete();
            OtpCode::query()->where('user_id', $user->id)->whereNull('invalidated_at')->update(['invalidated_at' => now()]);

            return true;
        }, 3);
    }

    private function account(string $email): ?User
    {
        $users = User::query()->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->limit(2)->lockForUpdate()->get();

        return $users->count() === 1 ? $users->first() : null;
    }

    private function reserveSend(string $email, string $purpose = 'reset'): bool
    {
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new LogicException('Recovery budgets require an application key.');
        }
        $key = hash_hmac('sha256', $purpose."\0".$email, $appKey);
        DB::table('account_link_budgets')->insertOrIgnore(['key' => $key, 'send_timestamps' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $budget = DB::table('account_link_budgets')->where('key', $key)->lockForUpdate()->first();
        $now = now()->getTimestamp();
        $history = array_values(array_filter(json_decode($budget->send_timestamps, true, flags: JSON_THROW_ON_ERROR), fn (int $time): bool => $time > $now - 900));
        if (count($history) >= 3 || ($history !== [] && end($history) > $now - 60)) {
            return false;
        }
        $history[] = $now;
        DB::table('account_link_budgets')->where('key', $key)->update(['send_timestamps' => json_encode($history, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

        return true;
    }

    public function sendInvitation(int $id): void
    {
        $delivery = DB::transaction(function () use ($id): ?array {
            $hint = DB::table('staff_invitations')->where('id', $id)->first();
            if (! $hint) {
                return null;
            }
            $tenant = Tenant::query()->whereKey($hint->tenant_id)->lockForUpdate()->first();
            $users = User::query()->whereIn('id', [$hint->user_id, $hint->created_by])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $invitation = DB::table('staff_invitations')->where('id', $id)->lockForUpdate()->first();
            $user = $users->get($hint->user_id);
            $sender = $users->get($invitation->created_by);
            if (! $tenant || ! $user || ! $sender || ! $this->eligibleInvitation($tenant, $user, $invitation)
                || ! $this->inviterAllowed($tenant, $sender, $invitation->role) || ! $this->reserveSend($invitation->email, 'invite')) {
                return null;
            }
            $user->forceFill(['session_version' => $user->session_version + 1])->save();
            $token = bin2hex(random_bytes(32));
            $digest = hash('sha256', $token);
            DB::table('account_links')->updateOrInsert(['user_id' => $user->id, 'purpose' => 'invite'], [
                'email' => $invitation->email, 'tenant_id' => $tenant->id, 'role' => $invitation->role, 'token_hash' => $digest,
                'session_version' => $user->session_version, 'delivery_status' => 'pending', 'expires_at' => $invitation->expires_at,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$user->id, $invitation->email, $token, $digest];
        }, 3);
        if ($delivery !== null) {
            $this->deliver($delivery, 60, 'invite');
        }
    }

    public function consumeInvitation(string $email, string $token, string $password): bool
    {
        $email = strtolower(trim($email));
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }

        return DB::transaction(function () use ($email, $token, $password): bool {
            $matches = User::query()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get();
            $hint = $matches->count() === 1 ? $matches->first() : null;
            if (! $hint || $hint->tenant_id === null) {
                return false;
            }
            $tenant = Tenant::query()->whereKey($hint->tenant_id)->lockForUpdate()->first();
            $invitation = DB::table('staff_invitations')->where('user_id', $hint->id)->first();
            if (! $tenant || ! $invitation || $invitation->created_by === null) {
                return false;
            }
            $users = User::query()->whereIn('id', [$hint->id, $invitation->created_by])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = $users->get($hint->id);
            $sender = $users->get($invitation->created_by);
            $invitation = DB::table('staff_invitations')->where('id', $invitation->id)->lockForUpdate()->first();
            $link = DB::table('account_links')->where('user_id', $hint->id)->where('purpose', 'invite')->lockForUpdate()->first();
            if (! $user || ! $sender || ! $this->eligibleInvitation($tenant, $user, $invitation) || ! $this->inviterAllowed($tenant, $sender, $invitation->role)
                || ! $link || $link->delivery_status !== 'sent' || $link->email !== $email || $user->email !== $email
                || (int) $link->tenant_id !== (int) $tenant->id || $link->role !== $user->role
                || (int) $link->session_version !== $user->session_version || now()->greaterThanOrEqualTo($link->expires_at)
                || ! hash_equals($link->token_hash, hash('sha256', $token))) {
                return false;
            }
            $user->forceFill(['password' => $password, 'is_active' => true, 'email_verified_at' => null, 'is_otp_verified' => false])->save();
            DB::table('staff_invitations')->where('id', $invitation->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now()]);
            DB::table('account_links')->where('user_id', $user->id)->delete();
            DB::table('administration_events')->insert(['tenant_id' => $tenant->id, 'actor_id' => $user->id, 'subject_user_id' => $user->id, 'event' => 'invitation.accepted', 'details' => json_encode(['role' => $user->role]), 'created_at' => now()]);

            return true;
        }, 3);
    }

    private function eligibleInvitation(Tenant $tenant, User $user, object $invitation): bool
    {
        return in_array($tenant->status, ['pending', 'active'], true) && app(PlanEligibility::class)->valid($tenant)
            && (int) $invitation->tenant_id === (int) $tenant->id && (int) $user->tenant_id === (int) $tenant->id
            && $invitation->status === 'pending' && now()->lessThan($invitation->expires_at) && ! $user->is_active
            && ! $user->is_platform_admin && $invitation->email === $user->email && $invitation->role === $user->role
            && in_array($user->role, ['owner', 'manager', 'cashier', 'storekeeper', 'accountant'], true);
    }

    private function inviterAllowed(Tenant $tenant, User $sender, string $role): bool
    {
        $access = app(Capabilities::class);
        if ($role === 'owner') {
            return $access->platform($sender);
        }

        return app(TenantContext::class)->runForTenant($tenant, fn (): bool => $access->allows($sender, 'staff.manage', $tenant));
    }

    /** @param array{int, string, string, string} $delivery */
    private function deliver(array $delivery, int $ttl, string $purpose): void
    {
        DB::afterCommit(function () use ($delivery, $ttl, $purpose): void {
            [$id, $email, $token, $digest] = $delivery;
            $status = 'failed';
            try {
                $transport = config('mail.mailers.'.config('mail.default').'.transport');
                if (in_array($transport, ['smtp', 'sendmail', 'ses', 'postmark', 'resend'], true)
                    || ($transport === 'array' && app()->environment('testing'))) {
                    $route = $purpose === 'invite' ? 'invitation.show' : 'password.reset';
                    $origin = rtrim((string) config('app.url'), '/');
                    if (app()->environment('production') && parse_url($origin, PHP_URL_SCHEME) !== 'https') {
                        throw new LogicException('Configure the canonical HTTPS site origin.');
                    }
                    $url = $origin.route($route, absolute: false).'#'.http_build_query(['token' => $token, 'email' => $email]);
                    Mail::to($email)->send(new AccountRecoveryMail($url, $ttl, $purpose));
                    $status = 'sent';
                }
            } catch (Throwable $exception) {
                Log::warning('Account link delivery failed.', ['exception_class' => $exception::class]);
            }
            DB::table('account_links')->where('user_id', $id)->where('purpose', $purpose)->where('token_hash', $digest)
                ->update(['delivery_status' => $status, 'updated_at' => now()]);
        });
    }
}
