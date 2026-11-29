<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Support\Exact;
use App\Support\PlanEligibility;
use App\TenantStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PublicDirectoryQuery
{
    public const SHOPS_PER_PAGE = 9;

    public const PRODUCTS_PER_SHOP = 6;

    public function home(string $search = '', string $category = ''): array
    {
        $tables = Schema::getTableListing(schemaQualified: false);
        $hasPlans = in_array('staff_invitations', $tables, true);
        $catalog = $hasPlans && in_array('catalog_imports', $tables, true);
        $inventory = in_array('stock_movements', $tables, true);
        $shopsQuery = $hasPlans ? $this->shops() : Tenant::query()->whereRaw('1 = 0');
        $pattern = $this->pattern($search);
        if ($search !== '') {
            $shopsQuery->where(function (Builder $matches) use ($catalog, $pattern): void {
                $matches->whereRaw("name like ? escape '!'", [$pattern])
                    ->orWhereHas('products', fn (Builder $items) => $this->published($items, $catalog)->whereRaw("products.name like ? escape '!'", [$pattern]));
            });
        }
        if ($category !== '') {
            $shopsQuery->where('category', $category);
        }

        $count = ['products' => fn (Builder $items) => $this->published($items, $catalog)];
        $counts = (clone $shopsQuery)->select('id')->withCount($count);
        $totals = DB::query()->fromSub($counts, 'directory')->selectRaw('COUNT(*) AS shops, COALESCE(SUM(products_count), 0) AS products')->first();
        $shops = $shopsQuery->select(self::SHOP_FIELDS)
            ->when(in_array('public_shop_contacts', $tables, true), fn ($query) => $query->selectSub(Tenant::confirmedContactFingerprint(), 'confirmed_contact_hash'))
            ->with(['products' => function (Builder|HasMany $items) use ($catalog, $inventory, $search, $pattern): void {
                $this->productFields($items, $catalog, $inventory)
                    ->when($search !== '', fn ($query) => $query->orderByRaw("case when products.name like ? escape '!' then 0 else 1 end", [$pattern]))
                    ->orderBy('name')->orderBy('id')->limit(self::PRODUCTS_PER_SHOP);
            }])
            ->withCount($count)->orderBy('name')->orderBy('id')->paginate(self::SHOPS_PER_PAGE, total: (int) $totals->shops);
        abort_if($shops->currentPage() > $shops->lastPage(), 404);
        $shops->appends(array_filter(['q' => $search, 'category' => $category], fn ($value) => $value !== ''));
        $shops->through(fn (Tenant $shop): array => [
            ...$this->shopData($shop),
            'product_count' => $shop->products_count,
            'products' => $shop->products->map($this->productData(...))->all(),
        ]);
        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->limit(12)->get(['id', 'name', 'tagline', 'price_monthly'])
            ->map(fn (SubscriptionPlan $plan): array => ['id' => $plan->id, 'name' => $plan->name, 'tagline' => $plan->tagline, 'price' => $plan->price_monthly])->all();

        return ['filters' => ['q' => $search, 'category' => $category], 'shops' => $shops->toArray(), 'plans' => $plans, 'stats' => ['shops' => $shops->total(), 'products' => (int) $totals->products]];
    }

    private const SHOP_FIELDS = ['id', 'name', 'slug', 'description', 'category', 'phone', 'email', 'address'];

    private function pattern(string $text): string
    {
        return '%'.strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    private function shops(): Builder
    {
        return $this->withDirectoryPlan(Tenant::query())->where('status', TenantStatus::Active->value)->where('is_public_in_directory', true);
    }

    private function published(Builder|HasMany $items, bool $catalog): Builder|HasMany
    {
        return $items->withoutGlobalScope('tenant')->where('is_published_publicly', true)
            ->when($catalog, fn ($query) => $query->whereNull('archived_at'));
    }

    private function productFields(Builder|HasMany $items, bool $catalog = true, bool $inventory = true): Builder|HasMany
    {
        return $this->published($items, $catalog)->select(['id', 'tenant_id', 'name', 'description', 'unit', 'selling_price', 'image_url'])
            ->when($catalog, fn ($query) => $query->addSelect('image_path'))
            ->when($inventory, fn ($query) => $query->addSelect('selling_price_minor'))
            ->selectSub($this->stock($inventory), 'has_stock');
    }

    private function stock(bool $hasInventorySchema): QueryBuilder
    {
        return DB::table('inventory_batch_items as stock')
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
    }

    private function shopData(Tenant $shop): array
    {
        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'slug' => $shop->slug,
            'description' => $shop->description,
            'category' => $shop->category,
            'phone' => $shop->hasConfirmedContact() ? $this->phone($shop->phone) : null,
            'email' => $shop->hasConfirmedContact() && filter_var($shop->email, FILTER_VALIDATE_EMAIL) ? $shop->email : null,
            'address' => $shop->address,
        ];
    }

    private function productData(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'unit' => $product->unit,
            'price' => $product->selling_price_minor === null ? $product->selling_price : Exact::format((int) $product->selling_price_minor, 2),
            'image_url' => $product->image_path ? route('public.product-image', $product->id) : $this->image($product->image_url),
            'availability' => $product->has_stock ? 'in_stock' : 'out_of_stock',
        ];
    }

    public function visibleProduct(int $id): Builder
    {
        return $this->productFields(Product::query())->whereKey($id)
            ->whereIn('tenant_id', $this->shops()->select('id'));
    }

    public function profile(int $shopId, ?int $productId = null, string $search = ''): ?array
    {
        $shop = $this->shops()->whereKey($shopId)->select([...self::SHOP_FIELDS, 'working_hours', 'publish_working_hours'])
            ->selectSub(Tenant::confirmedContactFingerprint(), 'confirmed_contact_hash')->first();
        if (! $shop) {
            return null;
        }
        $days = array_flip(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Mon-Fri']);
        $hours = $shop->publish_working_hours ? array_filter(array_intersect_key($shop->working_hours ?? [], $days), fn ($value) => is_string($value) && $value !== '') : [];
        $details = ['shop' => [...$this->shopData($shop), 'hours' => $hours]];
        if ($productId !== null) {
            $product = $this->visibleProduct($productId)->where('tenant_id', $shopId)->first();

            return $product ? [...$details, 'product' => $this->productData($product)] : null;
        }

        $products = $this->productFields($shop->products())
            ->when($search !== '', fn ($query) => $query->whereRaw("products.name like ? escape '!'", [$this->pattern($search)]))
            ->orderBy('name')->orderBy('id')->paginate(12);
        if ($products->currentPage() > $products->lastPage()) {
            return null;
        }

        if ($search !== '') {
            $products->appends(['q' => $search]);
        }

        return [...$details, 'q' => $search, 'products' => $products->through($this->productData(...))->toArray()];
    }

    public function canonicalUrl(Product $product): ?string
    {
        $origin = rtrim((string) config('app.url'), '/');
        $parts = parse_url($origin);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || array_diff(array_keys($parts), ['scheme', 'host', 'port']) || ! filter_var($origin, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $origin.route('directory.product', [$product->tenant_id, $product->id], false);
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
        $sqlite = $shops->getConnection()->getDriverName() === 'sqlite';
        foreach (['schema_version', 'max_users', 'max_products'] as $key) {
            $type = $sqlite ? "json_type(plan_snapshot_json, '$.$key')" : "json_type(json_extract(plan_snapshot_json, '$.$key'))";
            $shops->whereRaw("lower($type) = 'integer'")->where("plan_snapshot_json->$key", '>=', 0);
        }
        $features = "json_extract(plan_snapshot_json, '$.features')";
        if ($sqlite) {
            $placeholders = implode(',', array_fill(0, count(PlanEligibility::FEATURES), '?'));
            $shops->whereRaw("not exists (select 1 from json_each(plan_snapshot_json, '$.features') where key not in ($placeholders) or type not in ('true','false'))", PlanEligibility::FEATURES);
        } else {
            $paths = [];
            foreach (PlanEligibility::FEATURES as $feature) {
                $paths[] = "'$.$feature'";
                $type = "json_type(json_extract($features, '$.$feature'))";
                $shops->whereRaw("($type is null or $type = 'BOOLEAN')");
            }
            $shops->whereRaw("json_length(json_remove($features, ".implode(',', $paths).')) = 0');
        }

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
