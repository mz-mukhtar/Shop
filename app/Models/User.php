<?php

namespace App\Models;

use App\OtpPurpose;
use App\Services\OtpService;
use App\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'username', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_otp_verified' => 'boolean',
            'permissions_json' => 'array',
            'is_active' => 'boolean',
            'is_platform_admin' => 'boolean',
            'session_version' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                $user->is_otp_verified = false;
            }
            if ($user->isDirty(['password', 'email', 'role', 'tenant_id', 'permissions_json', 'is_active', 'is_platform_admin'])) {
                if (! $user->isDirty('session_version')) {
                    $version = (int) $user->getRawOriginal('session_version');
                    if ($version >= 2147483647) {
                        throw new \LogicException('Account session version exhausted.');
                    }
                    $user->session_version = $version + 1;
                }
                $user->remember_token = Str::random(60);
            }
        });
        static::updated(function (User $user): void {
            if ($user->wasChanged(['password', 'email', 'role', 'tenant_id', 'permissions_json', 'is_active', 'is_platform_admin', 'session_version'])) {
                DB::table('account_links')->where('user_id', $user->id)->delete();
                OtpCode::query()->where('user_id', $user->id)->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            }
        });
    }

    public function sendEmailVerificationNotification(): void
    {
        app(OtpService::class)->generate($this->email, OtpPurpose::VerifyEmail, $this);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin->value;
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role->value;
    }
}
