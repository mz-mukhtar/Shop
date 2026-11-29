<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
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
        'customer_id',
        'user_id',
        'reference_no',
        'sold_at',
        'customer_type',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total',
        'tax_mode',
        'tax_rate',
        'tax_inclusive',
        'payment_method',
        'total_cogs',
        'gross_profit',
        'notes',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'tax_inclusive' => 'boolean',
            'total_cogs' => 'decimal:2',
            'gross_profit' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    public function batchAllocations(): HasManyThrough
    {
        return $this->hasManyThrough(
            SaleBatchAllocation::class,
            SaleLine::class,
            'sale_id',
            'sale_line_id'
        );
    }
}
