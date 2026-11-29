<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Exact;
use Database\Factories\InventoryBatchItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBatchItem extends Model
{
    /** @use HasFactory<InventoryBatchItemFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'batch_id',
        'product_id',
        'qty_received',
        'qty_remaining',
        'unit_purchase_cost',
        'unit_transport_cost',
        'unit_labor_cost',
        'landed_unit_cost',
        'suggested_selling_price',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'unit_purchase_cost' => 'decimal:4',
            'unit_transport_cost' => 'decimal:4',
            'unit_labor_cost' => 'decimal:4',
            'landed_unit_cost' => 'decimal:4',
            'suggested_selling_price' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            abort_if($item->getRawOriginal('stock_status') !== 'legacy', 409, 'inventory.immutable');
        });
        static::deleting(function (self $item): void {
            abort_if($item->stock_status !== 'legacy', 409, 'inventory.immutable');
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Preserve only an exact historical suggested-price snapshot; do not invent a pricing policy. */
    public function getSuggestedPriceAttribute(): ?string
    {
        return $this->suggested_selling_price_minor === null ? null
            : Exact::format((int) $this->suggested_selling_price_minor, 2);
    }
}
