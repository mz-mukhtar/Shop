<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Support\Capabilities;

class SupplierPolicy
{
    public function __construct(private Capabilities $access) {}

    public function view(User $user, Supplier $resource): bool
    {
        return $this->access->allows($user, 'suppliers.view', $resource);
    }

    public function update(User $user, Supplier $resource): bool
    {
        return $this->access->allows($user, 'suppliers.manage', $resource);
    }
}
