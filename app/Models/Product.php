<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'category_id',
        'sku',
        'barcode',
        'name',
        'description',
        'unit',
        'image_url',
        'selling_price',
        'low_stock_threshold',
        'parameters_json',
        'is_published_publicly',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'parameters_json' => 'array',
            'is_published_publicly' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function batchItems(): HasMany
    {
        return $this->hasMany(InventoryBatchItem::class);
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    /**
     * Live on-hand quantity summed across all received batches for this product.
     */
    public function getLiveStockQuantityAttribute(): int
    {
        return (int) $this->batchItems()->sum('qty_remaining');
    }

    /**
     * On-hand stock value using the latest landed cost per batch item.
     */
    public function getLiveStockValueAttribute(): float
    {
        return (float) $this->batchItems()->get()->sum(
            fn (InventoryBatchItem $item): float => $item->qty_remaining * $item->landed_unit_cost
        );
    }

    /**
     * Show a low-stock badge when on-hand stock drops to the configured threshold.
     */
    public function getIsLowStockAttribute(): bool
    {
        return $this->live_stock_quantity > 0
            && $this->live_stock_quantity <= $this->low_stock_threshold;
    }

    /**
     * Products are only visible on the public live showcase when published.
     */
    public function scopePublished($query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('is_published_publicly', true);
    }
}
