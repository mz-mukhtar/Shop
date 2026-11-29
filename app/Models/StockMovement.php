<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => abort(409, 'inventory.immutable'));
        static::deleting(fn () => abort(409, 'inventory.immutable'));
    }

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime', 'quantity_delta_milli' => 'integer', 'purchase_delta_cost4' => 'integer', 'transport_delta_cost4' => 'integer', 'labor_delta_cost4' => 'integer'];
    }
}
