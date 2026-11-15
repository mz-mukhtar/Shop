<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Exact;
use Database\Factories\InventoryBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    /** @use HasFactory<InventoryBatchFactory> */
    use BelongsToTenant, HasFactory;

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
            'available_at' => 'immutable_datetime',
            'transport_total' => 'decimal:2',
            'labor_total' => 'decimal:2',
            'target_markup_percent' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $batch): void {
            abort_if($batch->getRawOriginal('posting_status') === 'posted', 409, 'inventory.immutable');
        });
        static::deleting(function (self $batch): void {
            abort_if($batch->posting_status === 'posted', 409, 'inventory.immutable');
        });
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

    public function getStockValueAttribute(): string
    {
        abort_unless($this->posting_status === 'posted', 409, 'inventory.legacy_pending');
        $value = 0;
        foreach (['purchase', 'transport', 'labor'] as $component) {
            $value = Exact::add($value, (int) $this->items()->sum($component.'_remaining_cost4'), Exact::COST_MAX);
        }

        return Exact::format($value, 4);
    }
}
