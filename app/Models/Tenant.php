<?php

namespace App\Models;

use App\TaxMode;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'plan_id',
        'name',
        'slug',
        'logo',
        'banner',
        'description',
        'category',
        'phone',
        'email',
        'address',
        'working_hours',
        'publish_working_hours',
        'is_public_in_directory',
        'status',
        'tax_mode',
        'tax_rate',
        'tax_inclusive',
        'default_target_markup',
        'default_transport_cost',
        'default_labor_cost',
        'parameter_schema_json',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'working_hours' => 'array',
            'publish_working_hours' => 'boolean',
            'assignment_starts_at' => 'datetime',
            'assignment_ends_at' => 'datetime',
            'plan_snapshot_json' => 'array',
            'parameter_schema_json' => 'array',
            'is_public_in_directory' => 'boolean',
            'tax_inclusive' => 'boolean',
            'tax_rate' => 'decimal:4',
            'default_target_markup' => 'decimal:4',
            'default_transport_cost' => 'decimal:2',
            'default_labor_cost' => 'decimal:2',
        ];
    }

    public function contactHash(): string
    {
        return hash('sha256', json_encode([$this->phone, $this->email], JSON_THROW_ON_ERROR));
    }

    public static function confirmedContactFingerprint(): Builder
    {
        return DB::table('public_shop_contacts')->select('fingerprint')->whereColumn('tenant_id', 'tenants.id');
    }

    public function hasConfirmedContact(): bool
    {
        return $this->confirmed_contact_hash !== null && hash_equals($this->confirmed_contact_hash, $this->contactHash());
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function inventoryBatches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    public function inventoryBatchItems(): HasMany
    {
        return $this->hasMany(InventoryBatchItem::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Effective tax rate for the tenant, derived from the configured tax mode.
     */
    public function effectiveTaxRate(): float
    {
        return match ($this->tax_mode) {
            TaxMode::Vat15->value => 15.0,
            TaxMode::Tot2->value => 2.0,
            TaxMode::Tot10->value => 10.0,
            TaxMode::Custom->value => (float) $this->tax_rate,
            default => 0.0,
        };
    }

    /**
     * Split a price into net + tax amounts using the tenant's tax mode.
     *
     * @return array{net: float, tax: float, total: float}
     */
    public function calculateTax(float $gross): array
    {
        $rate = $this->effectiveTaxRate();

        if ($rate <= 0) {
            return ['net' => $gross, 'tax' => 0.0, 'total' => $gross];
        }

        if ($this->tax_inclusive) {
            $net = $gross / (1 + $rate / 100);

            return ['net' => round($net, 2), 'tax' => round($gross - $net, 2), 'total' => $gross];
        }

        $tax = $gross * $rate / 100;

        return ['net' => $gross, 'tax' => round($tax, 2), 'total' => round($gross + $tax, 2)];
    }

    /**
     * Tax label for UI display.
     */
    public function taxLabel(): string
    {
        return match ($this->tax_mode) {
            TaxMode::Vat15->value => 'VAT 15%',
            TaxMode::Tot2->value => 'ToT 2%',
            TaxMode::Tot10->value => 'ToT 10%',
            TaxMode::Custom->value => 'Custom ('.$this->tax_rate.'%)',
            default => 'No tax',
        };
    }
}
