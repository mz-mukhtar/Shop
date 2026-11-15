<?php

namespace Tests\Feature;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PublicDirectoryQuery;
use App\Support\TenantResolver;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicDirectoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_public_shop_and_published_product_matrix_and_safe_payload(): void
    {
        $visible = Tenant::factory()->create(['name' => 'Public shop']);
        $hidden = Tenant::factory()->create(['is_public_in_directory' => false, 'name' => 'Hidden shop']);
        $pending = Tenant::factory()->create(['status' => 'pending', 'name' => 'Pending shop']);
        $suspended = Tenant::factory()->create(['status' => 'suspended', 'name' => 'Suspended shop']);
        foreach ([$visible, $hidden, $pending, $suspended] as $shop) {
            $this->withinTenant($shop, function () use ($shop): void {
                $product = Product::factory()->create(['name' => $shop->name.' product', 'selling_price' => '125.50', 'parameters_json' => ['private' => 'secret'], 'image_url' => 'javascript:alert(1)']);
                InventoryBatchItem::factory()->create(['product_id' => $product->id, 'qty_remaining' => 1]);
                Product::factory()->unpublished()->create(['name' => 'Private product']);
            });
        }
        SubscriptionPlan::query()->update(['is_active' => false]);
        SubscriptionPlan::factory()->create(['name' => 'Advertised', 'price_monthly' => '100.00']);
        SubscriptionPlan::factory()->create(['name' => 'Hidden plan', 'is_active' => false]);

        $response = $this->get('/');
        $response->assertInertia(fn (Assert $page) => $page->component('Welcome', true)
            ->has('shops.data', 1)->where('shops.data.0.name', 'Public shop')
            ->has('shops.data.0.products', 1)->where('shops.data.0.products.0.price', '125.50')
            ->where('shops.data.0.products.0.availability', 'in_stock')->where('shops.data.0.products.0.image_url', null)
            ->where('stats.shops', 1)->where('stats.products', 1)->has('plans', 1)->etc());
        $props = $response->viewData('page')['props'];
        $this->assertStringNotContainsString('"password":', json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('"remember_token":', json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertSame(['id', 'name', 'description', 'unit', 'price', 'image_url', 'availability'], array_keys($props['shops']['data'][0]['products'][0]));
        foreach (['Hidden shop', 'Pending shop', 'Suspended shop', 'Private product', 'unit_purchase_cost', 'landed_unit_cost', 'qty_remaining', 'total_stock', 'parameters_json', 'permissions_json', 'Hidden plan', 'financial'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($props, JSON_THROW_ON_ERROR));
        }
        $this->assertSame($visible->id, TenantResolver::fromSlug($visible->slug)->id);
        $this->assertNull(TenantResolver::fromSlug($hidden->slug));
        $this->assertNull(TenantResolver::fromSlug($pending->slug));
        $this->assertNull(TenantResolver::fromSlug($suspended->slug));
        $this->assertNull(TenantResolver::fromSlug('unknown'));
    }

    public function test_empty_directory_and_missing_stock_are_safe(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Welcome', true)->has('shops.data', 0)->where('stats.shops', 0)->where('stats.products', 0)->etc());
        $tenant = Tenant::factory()->create();
        $this->withinTenant($tenant, fn () => Product::factory()->create());
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('shops.data.0.products.0.availability', 'out_of_stock')->etc());
    }

    public function test_an_authenticated_user_still_browses_all_public_shops(): void
    {
        $a = Tenant::factory()->create(['name' => 'A shop']);
        $b = Tenant::factory()->create(['name' => 'B shop']);
        $user = User::factory()->create(['tenant_id' => $a->id]);
        $this->withinTenant($a, fn () => Product::factory()->create());
        $this->withinTenant($b, fn () => Product::factory()->create());
        $this->withSession(['auth_version' => $user->session_version])->actingAs($user)->get('/?tenant_id='.$a->id)->assertInertia(fn (Assert $page) => $page->has('shops.data', 2)->where('stats.products', 2)->missing('auth')->etc());
    }

    public function test_corrupt_cross_tenant_stock_is_not_used_for_public_availability(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create(['is_public_in_directory' => false]);
        $product = $this->withinTenant($a, fn () => Product::factory()->create());
        $item = $this->withinTenant($b, fn () => InventoryBatchItem::factory()->create());
        DB::table('inventory_batch_items')->where('id', $item->id)->update(['product_id' => $product->id]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('shops.data.0.products.0.availability', 'out_of_stock')->etc());
        DB::table('inventory_batch_items')->where('id', $item->id)->update(['tenant_id' => $a->id]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('shops.data.0.products.0.availability', 'out_of_stock')->etc());
    }

    public function test_shop_pagination_product_bounds_and_query_count(): void
    {
        Tenant::factory()->count(PublicDirectoryQuery::SHOPS_PER_PAGE + 1)->create()->each(function (Tenant $tenant): void {
            $this->withinTenant($tenant, fn () => Product::factory()->count(8)->create());
        });
        DB::enableQueryLog();
        $response = $this->get('/');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $response->assertInertia(fn (Assert $page) => $page->has('shops.data', 9)->has('shops.data.0.products', 6)
            ->where('shops.data.0.product_count', 8)->where('shops.total', 10)->where('stats.products', 80)->etc());
        $selects = array_filter($queries, fn (array $query): bool => str_starts_with(strtolower(ltrim($query['query'])), 'select'));
        $this->assertLessThanOrEqual(7, count($selects));
        $firstIds = array_column($response->viewData('page')['props']['shops']['data'], 'id');
        $second = $this->get('/?page=2');
        $second->assertInertia(fn (Assert $page) => $page->has('shops.data', 1)->where('shops.current_page', 2)->etc());
        $this->assertNotContains($second->viewData('page')['props']['shops']['data'][0]['id'], $firstIds);
        $this->get('/?page=3')->assertNotFound();
        $this->getJson('/?page=-1')->assertJsonValidationErrors('page');
        $this->getJson('/?page=10001')->assertJsonValidationErrors('page');
    }
}
