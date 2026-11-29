<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** @use HasFactory<Database\Factories\SubscriptionPlanFactory> */
    use HasFactory;

    public const TIERS = [
        [
            'name' => 'Basic',
            'slug' => 'basic',
            'tagline' => 'For a single shop getting started with live inventory.',
            'price_monthly' => 250.00,
            'max_users' => 3,
            'max_products' => 100,
            'sort_order' => 1,
            'features_json' => ['live_showcase' => true, 'walk_in_pos' => true, 'multi_language' => true, 'inventory_batches' => true],
        ],
        [
            'name' => 'Standard',
            'slug' => 'standard',
            'tagline' => 'For growing shops that need batches, suppliers, and reports.',
            'price_monthly' => 500.00,
            'max_users' => 8,
            'max_products' => 500,
            'sort_order' => 2,
            'features_json' => ['live_showcase' => true, 'walk_in_pos' => true, 'multi_language' => true, 'inventory_batches' => true, 'expenses' => true],
        ],
        [
            'name' => 'Business',
            'slug' => 'business',
            'tagline' => 'For multi-branch operators with full accounting needs.',
            'price_monthly' => 900.00,
            'max_users' => 25,
            'max_products' => 5000,
            'sort_order' => 3,
            'features_json' => ['live_showcase' => true, 'walk_in_pos' => true, 'multi_language' => true, 'inventory_batches' => true, 'expenses' => true, 'multi_branch' => true, 'role_permissions' => true, 'api_access' => true],
        ],
    ];

    /** @return Collection<int, self> */
    public static function offered(): Collection
    {
        return self::query()->where('is_active', true)->whereIn('slug', array_column(self::TIERS, 'slug'))
            ->orderBy('sort_order')->orderBy('id')->get()->filter(fn (self $plan): bool => $plan->isOffered())->values();
    }

    public function isOffered(): bool
    {
        foreach (self::TIERS as $tier) {
            if ($this->slug === $tier['slug']) {
                return $this->is_active && $this->name === $tier['name']
                    && $this->price_monthly === number_format($tier['price_monthly'], 2, '.', '')
                    && (int) $this->max_users === $tier['max_users'] && (int) $this->max_products === $tier['max_products']
                    && $this->features_json == $tier['features_json']
                    && is_array($this->features_json) && count(array_filter($this->features_json, 'is_bool')) === count($this->features_json);
            }
        }

        return false;
    }

    protected $fillable = [
        'name',
        'slug',
        'tagline',
        'price_monthly',
        'max_users',
        'max_products',
        'features_json',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'features_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'plan_id');
    }
}
