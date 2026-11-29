<?php

namespace App\Support;

use App\Models\Tenant;
use App\TenantStatus;

class TenantResolver
{
    public static function fromSlug(string $slug): ?Tenant
    {
        return Tenant::query()
            ->where('slug', $slug)
            ->where('status', TenantStatus::Active->value)
            ->where('is_public_in_directory', true)
            ->first();
    }
}
