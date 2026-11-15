<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReceipt extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['payload_json' => 'array', 'posted_at' => 'immutable_datetime', 'lock_version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $receipt): void {
            abort_if($receipt->getRawOriginal('status') === 'posted', 409, 'inventory.immutable');
        });
        static::deleting(fn () => abort(409, 'inventory.immutable'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class);
    }
}
