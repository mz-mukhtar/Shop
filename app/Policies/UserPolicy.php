<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Capabilities;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function __construct(private Capabilities $access) {}

    public function update(User $actor, User $staff): Response
    {
        if ((int) $actor->tenant_id !== (int) $staff->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $this->access->allows($actor, 'staff.manage', $staff) ? Response::allow() : Response::deny();
    }
}
