<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use App\Support\TenantOwnership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), app(TenantContext::class)->requireId());
        });
        static::saving(function (Model $model): void {
            app(TenantOwnership::class)->validate($model);
        });
        static::updating(function (Model $model): void {
            app(TenantOwnership::class)->validate($model);
        });
        static::deleting(function (Model $model): void {
            app(TenantOwnership::class)->assertOwned($model);
        });
    }
}
