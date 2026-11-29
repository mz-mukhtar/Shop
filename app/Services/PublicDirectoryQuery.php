<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Support\Exact;
use App\TenantStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PublicDirectoryQuery
{
    public const SHOPS_PER_PAGE = 9;

    public const PRODUCTS_PER_SHOP = 6;

    /** @return array{shops: array<string, mixed>, plans: array<int, array<string, mixed>>, stats: array<string, int>} */
    public function home(): array
    {
        $tables = Schema::getTableListing(schemaQualified: false);
        $hasPlanSchema = in_array('staff_invitations', $tables, true);
        $publicShops = Tenant::query()->where('status', TenantStatus::Active->value)->where('is_public_in_directory', true);
        if ($hasPlanSchema) {
            $this->withDirectoryPlan($publicShops);
        } else {
            $publicShops->whereRaw('1 = 0');
        }
        $hasCatalogSchema = $hasPlanSchema && in_array('catalog_imports', $tables, true);
        $hasInventorySchema = in_array('stock_movements', $tables, true);
        $stock = DB::table('inventory_batch_items as stock')
            ->join('inventory_batches as batch', function (JoinClause $join): void {
                $join->on('batch.id', '=', 'stock.batch_id')->on('batch.tenant_id', '=', 'stock.tenant_id');
            })
            ->whereColumn('stock.product_id', 'products.id')->whereColumn('stock.tenant_id', 'products.tenant_id')
            ->where(function ($query) use ($hasInventorySchema): void {
                if ($hasInventorySchema) {
                    $query->where(fn ($posted) => $posted->where('batch.posting_status', 'posted')->whereNotNull('batch.available_at')->where('stock.stock_status', 'saleable')->where('stock.qty_remaining_milli', '>', 0))
                        ->orWhere(fn ($legacy) => $legacy->where('batch.posting_status', 'legacy')->where('stock.stock_status', 'legacy')->where('stock.qty_remaining', '>', 0));
                } else {
                    $query->where('stock.qty_remaining', '>', 0);
                }
            })->selectRaw('1')->limit(1);
        $counts = (clone $publicShops)->select('id')->withCount(['products' => fn (Builder $query): Builder => $query->withoutGlobalScope('tenant')->where('is_published_publicly', true)->when($hasCatalogSchema, fn (Builder $q) => $q->whereNull('archived_at'))]);
        $totals = DB::query()->fromSub($counts, 'directory')->selectRaw('COUNT(*) AS shops, COALESCE(SUM(products_count), 0) AS products')->first();
        $shops = (clone $publicShops)->select(['id', 'name', 'slug', 'description', 'category', 'phone', 'email', 'address'])
            ->with(['products' => function (Builder|HasMany $products) use ($stock, $hasCatalogSchema, $hasInventorySchema): void {
                $products->withoutGlobalScope('tenant')->where('is_published_publicly', true)
                    ->when($hasCatalogSchema, fn ($query) => $query->whereNull('archived_at'))
                    ->select($hasCatalogSchema ? ['id', 'tenant_id', 'name', 'description', 'unit', 'selling_price', 'image_url', 'image_path'] : ['id', 'tenant_id', 'name', 'description', 'unit', 'selling_price', 'image_url'])
                    ->when($hasInventorySchema, fn ($query) => $query->addSelect('selling_price_minor'))
                    ->selectSub($stock, 'has_stock')->orderBy('name')->orderBy('id')->limit(self::PRODUCTS_PER_SHOP);
            }])
            ->withCount(['products' => fn (Builder $products): Builder => $products->withoutGlobalScope('tenant')->where('is_published_publicly', true)->when($hasCatalogSchema, fn ($q) => $q->whereNull('archived_at'))])
            ->orderBy('name')->orderBy('id')->paginate(self::SHOPS_PER_PAGE, total: (int) $totals->shops);
        abort_if($shops->currentPage() > $shops->lastPage(), 404);
        $shops->through(fn (Tenant $shop): array => [
            'id' => $shop->id,
            'name' => $shop->name,
            'slug' => $shop->slug,
            'description' => $shop->description,
            'category' => $shop->category,
            'phone' => $this->phone($shop->phone),
            'email' => filter_var($shop->email, FILTER_VALIDATE_EMAIL) ? $shop->email : null,
            'address' => $shop->address,
            'product_count' => $shop->products_count,
            'products' => $shop->products->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'unit' => $product->unit,
                'price' => $product->selling_price_minor === null ? $product->selling_price : Exact::format((int) $product->selling_price_minor, 2),
                'image_url' => $product->image_path ? route('public.product-image', $product->id) : $this->image($product->image_url),
                'availability' => $product->has_stock ? 'in_stock' : 'out_of_stock',
            ])->all(),
        ]);
        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->limit(12)->get(['id', 'name', 'tagline', 'price_monthly'])
            ->map(fn (SubscriptionPlan $plan): array => ['id' => $plan->id, 'name' => $plan->name, 'tagline' => $plan->tagline, 'price' => $plan->price_monthly])->all();

        return ['shops' => $shops->toArray(), 'plans' => $plans, 'stats' => ['shops' => $shops->total(), 'products' => (int) $totals->products]];
    }

    public function shopBlocker(Tenant $tenant): ?string
    {
        if ($tenant->status !== TenantStatus::Active->value) {
            return 'inactive_shop';
        }
        if (! $this->withDirectoryPlan(Tenant::query()->whereKey($tenant->id))->exists()) {
            return 'directory_plan';
        }

        return $tenant->is_public_in_directory ? null : 'hidden_shop';
    }

    private function withDirectoryPlan(Builder $shops): Builder
    {
        return $shops->whereNotNull('plan_id')->where('plan_snapshot_json->schema_version', 1)->where('plan_snapshot_json->features->live_showcase', true)
            ->where('assignment_starts_at', '<=', now())->where(fn (Builder $query) => $query->whereNull('assignment_ends_at')->orWhere('assignment_ends_at', '>', now()));
    }

    private function phone(?string $phone): ?string
    {
        return $phone !== null && preg_match('/\A\+?[0-9][0-9 ()-]{5,30}\z/', $phone)
            ? preg_replace('/[^+0-9]/', '', $phone) : null;
    }

    public function image(?string $url): ?string
    {
        if ($url === null || strlen($url) > 2048 || preg_match('/[\x00-\x20]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return $url;
        }
        $parts = parse_url($url);

        return $parts !== false && ($parts['scheme'] ?? null) === 'https' && ! empty($parts['host'])
            && ! isset($parts['user']) && ! isset($parts['pass']) ? $url : null;
    }
}
