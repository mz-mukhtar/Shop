<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SaleLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class SaleLine extends Model
{
    /** @use HasFactory<SaleLineFactory> */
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
        'sale_id',
        'product_id',
        'description',
        'qty',
        'unit_price',
        'unit_cost',
        'line_total',
        'line_tax',
        'line_cogs',
        'line_profit',
        'is_custom_item',
        'parameters_json',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'line_total' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'line_cogs' => 'decimal:2',
            'line_profit' => 'decimal:2',
            'is_custom_item' => 'boolean',
            'parameters_json' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function batchAllocations(): HasMany
    {
        return $this->hasMany(SaleBatchAllocation::class);
    }

    /**
     * FIFO batch allocations for this line, oldest received batch first.
     *
     * @return Collection<int, SaleBatchAllocation>
     */
    public function fifoAllocations(): Collection
    {
        return $this->batchAllocations()
            ->with('inventoryBatchItem.batch')
            ->get()
            ->sortBy(fn (SaleBatchAllocation $allocation): string => (string) $allocation->inventoryBatchItem?->batch?->received_date?->timestamp)
            ->values();
    }
}
