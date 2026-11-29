<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SaleBatchAllocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleBatchAllocation extends Model
{
    /** @use HasFactory<SaleBatchAllocationFactory> */
    use BelongsToTenant, HasFactory;

    protected static function booted(): void
    {
        $protect = static function (self $record): void {
            abort_if($record->getRawOriginal('policy_version') !== null, 409, 'retail.immutable');
        };
        static::updating($protect);
        static::deleting($protect);
    }

    protected $fillable = [
        'tenant_id',
        'sale_line_id',
        'inventory_batch_item_id',
        'qty_allocated',
        'unit_landed_cost',
        'unit_purchase_cost',
        'unit_transport_cost',
        'unit_labor_cost',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'unit_landed_cost' => 'decimal:4',
            'unit_purchase_cost' => 'decimal:4',
            'unit_transport_cost' => 'decimal:4',
            'unit_labor_cost' => 'decimal:4',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class);
    }

    public function inventoryBatchItem(): BelongsTo
    {
        return $this->belongsTo(InventoryBatchItem::class);
    }
}
