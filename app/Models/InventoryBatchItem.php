<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBatchItem extends Model
{
    /** @use HasFactory<\Database\Factories\InventoryBatchItemFactory> */
    use HasFactory, BelongsToTenant;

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

    /**
     * Suggested retail price for the product when the batch has a positive markup.
     */
    public function getSuggestedPriceAttribute(): float
    {
        if ($this->suggested_selling_price > 0) {
            return (float) $this->suggested_selling_price;
        }

        if ($this->batch === null || $this->batch->target_markup_percent <= 0) {
            return (float) $this->landed_unit_cost;
        }

        return round((float) $this->landed_unit_cost * (1 + (float) $this->batch->target_markup_percent / 100), 2);
    }
}
