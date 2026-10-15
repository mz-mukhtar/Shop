<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    /** @use HasFactory<\Database\Factories\InventoryBatchFactory> */
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'batch_code',
        'supplier_id',
        'received_date',
        'reference_no',
        'transport_total',
        'labor_total',
        'target_markup_percent',
        'notes',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'transport_total' => 'decimal:2',
            'labor_total' => 'decimal:2',
            'target_markup_percent' => 'decimal:4',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryBatchItem::class, 'batch_id');
    }

    /**
     * Value of goods still on hand for this batch.
     */
    public function getStockValueAttribute(): float
    {
        return (float) $this->items()->get()->sum(
            fn (InventoryBatchItem $item): float => $item->qty_remaining * $item->landed_unit_cost
        );
    }
}
