<?php

namespace App\Support;

use App\Exceptions\MissingTenantContext;
use App\Models\Tenant;
use App\Models\User;
use App\TenantStatus;
use App\UserRole;
use Closure;

class TenantContext
{
    private ?int $tenantId = null;

    public function get(): ?int
    {
        return $this->tenantId;
    }

    public function requireId(): int
    {
        return $this->tenantId ?? throw new MissingTenantContext;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    /**
     * Trusted provisioning/console/fixture boundary. HTTP callers use runForUser.
     * Jobs must reauthorize actor/system authority before entering here.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runForTenant(Tenant $tenant, Closure $callback): mixed
    {
        if (! $tenant->exists) {
            throw new MissingTenantContext;
        }
        $previous = $this->tenantId;
        $this->tenantId = (int) $tenant->getKey();
        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runForUser(User $actor, Closure $callback): mixed
    {
        $account = User::query()->find($actor->getKey());
        abort_unless($account && $account->email_verified_at !== null, 403);
        $role = UserRole::tryFrom((string) $account->role);
        abort_if($role === null || $role === UserRole::SuperAdmin || $account->tenant_id === null, 403);
        abort_if(array_key_exists('is_active', $account->getAttributes()) && ! $account->is_active, 403);
        $tenant = Tenant::query()->whereKey($account->tenant_id)->where('status', TenantStatus::Active->value)->first();
        abort_unless($tenant, 403);

        return $this->runForTenant($tenant, $callback);
    }
}
