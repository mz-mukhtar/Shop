<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Support\Capabilities;

class CategoryPolicy
{
    public function __construct(private Capabilities $access) {}

    public function view(User $user, Category $resource): bool
    {
        return $this->access->allows($user, 'catalog.view', $resource);
    }

    public function update(User $user, Category $resource): bool
    {
        return $this->access->allows($user, 'catalog.manage', $resource);
    }
}
