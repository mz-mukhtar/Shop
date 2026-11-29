<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\InventoryQuery;
use App\Support\Exact;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToTenant, HasFactory;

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
            'archived_at' => 'datetime',
            'lock_version' => 'integer',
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

    /** Exact private quantities. Legacy inventory must be reconciled first. */
    public function getLiveStockQuantityAttribute(): string
    {
        $balance = app(InventoryQuery::class)->balance($this);
        abort_if($balance['legacy_pending'], 409, 'inventory.legacy_pending');

        return Exact::quantityText($balance['quantity_milli'], $this->unit);
    }

    public function getLiveStockValueAttribute(): string
    {
        $balance = app(InventoryQuery::class)->balance($this, true);
        abort_if($balance['legacy_pending'], 409, 'inventory.legacy_pending');

        return Exact::format($balance['value_cost4'], 4);
    }

    public function getIsLowStockAttribute(): bool
    {
        $balance = app(InventoryQuery::class)->balance($this);

        return ! $balance['legacy_pending'] && $this->low_stock_threshold_milli !== null
            && $balance['saleable_milli'] <= $this->low_stock_threshold_milli;
    }

    /**
     * Products are only visible on the public live showcase when published.
     */
    public function scopePublished($query): Builder
    {
        return $query->where('is_published_publicly', true);
    }
}
