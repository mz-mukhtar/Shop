<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Support\Capabilities;

class ProductPolicy
{
    public function __construct(private Capabilities $access) {}

    public function view(User $user, Product $product): bool
    {
        return $this->access->allows($user, 'catalog.view', $product);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->access->allows($user, 'catalog.manage', $product);
    }
}
