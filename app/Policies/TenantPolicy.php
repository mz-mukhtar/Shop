<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;

class TenantPolicy
{
    public function __construct(private Capabilities $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->allows($user, 'platform.tenants.manage');
    }

    public function view(User $user, Tenant $tenant): bool
    {
        return $this->access->allows($user, 'platform.tenants.manage');
    }

    public function create(User $user): bool
    {
        return $this->access->allows($user, 'platform.tenants.manage');
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $this->access->allows($user, 'shop.settings.update', $tenant);
    }
}
