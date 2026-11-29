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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function test_public_search_profiles_and_catalog_pagination_use_only_published_records(): void
    {
        $shop = Tenant::factory()->create(['name' => 'Rift Coffee', 'category' => 'Coffee', 'working_hours' => ['Sun' => '10–16']]);
        $item = $this->withinTenant($shop, function () {
            foreach (range(1, 14) as $i) {
                Product::factory()->create(['name' => sprintf('Blend %02d', $i)]);
            }
            Product::factory()->unpublished()->create(['name' => 'PrivateBlend']);

            return Product::factory()->create(['name' => 'Z rare coffee', 'parameters_json' => ['private' => 'internal memo']]);
        });
        $path = "/shops/{$shop->id}";
        $this->get('/?q=rare&category=Coffee')->assertInertia(fn (Assert $page) => $page->has('shops.data', 1)->where('shops.data.0.products.0.id', $item->id));
        $this->get('/?q=PrivateBlend')->assertInertia(fn (Assert $page) => $page->has('shops.data', 0));
        $this->get('/?q=Rift&category=Tools')->assertInertia(fn (Assert $page) => $page->has('shops.data', 0));
        $this->get($path)->assertInertia(fn (Assert $page) => $page->has('products.data', 12)->where('shop.hours', []));
        $this->get($path.'?q=rare')->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $item->id));
        $this->get($path.'?q=Blend')->assertInertia(fn (Assert $page) => $page->has('products.data', 12)->where('products.next_page_url', fn ($url) => str_contains($url, 'q=Blend')));
        $shop->update(['publish_working_hours' => true]);
        $this->get($path.'?page=2')->assertInertia(fn (Assert $page) => $page->has('products.data', 3)->where('products.data.2.id', $item->id)->where('shop.hours.Sun', '10–16'));
        $this->get($path.'?page=3')->assertNotFound();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $this->withSession(['auth_version' => $owner->session_version])->actingAs($owner);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('shop.phone', null)->where('shop.email', null));
        $this->patch('/shop/settings', ['name' => $shop->name, 'confirm_public_contact' => true])->assertRedirect();
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('shop.phone', $shop->phone)->where('shop.email', $shop->email));
        $this->patch('/shop/settings', ['name' => $shop->name, 'email' => 'revised@example.test'])->assertRedirect();
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('shop.email', null));
        $url = $path.'/products/'.$item->id;
        $html = $this->get($url)->assertOk();
        $version = $html->viewData('page')['version'];
        $json = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? ''])->get($url)->assertOk();
        $this->assertSame(['id', 'name', 'description', 'unit', 'price', 'image_url', 'availability'], array_keys($json->json('props.product')));
        foreach ([$html, $json] as $response) {
            foreach ([$owner->email, 'internal memo', 'selling_price_minor', 'image_path', 'stock_status', 'qty_remaining', 'parameters_json', 'lock_version', 'unit_purchase_cost'] as $private) {
                $response->assertDontSee($private, false);
            }
        }
    }

    public function test_hidden_product_shop_and_image_have_the_same_availability_boundary(): void
    {
        $shop = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $item = $this->withinTenant($shop, fn () => Product::factory()->create(['name' => 'Unique catalog specimen']));
        $image = 'tenants/'.$shop->id.'/products/'.Str::uuid().'.png';
        Storage::fake('local')->put($image, 'synthetic');
        DB::table('products')->where('id', $item->id)->update(['image_path' => $image]);
        $url = "/shops/{$shop->id}/products/{$item->id}";
        $media = '/media/products/'.$item->id;
        $this->get("/shops/{$other->id}/products/{$item->id}")->assertNotFound()->assertDontSee($item->name);
        $visible = function (bool $yes) use ($url, $media, $item): void {
            $this->get('/?q=specimen')->assertInertia(fn (Assert $page) => $page->has('shops.data', (int) $yes));
            $response = $this->get($url)->assertStatus($yes ? 200 : 404);
            if (! $yes) {
                $response->assertDontSee($item->name)->assertInertia(fn (Assert $page) => $page->component('Directory/Unavailable')->missing('product')->missing('shop'));
            }
            $this->get($media)->assertStatus($yes ? 200 : 404);
        };
        $visible(true);
        foreach (['is_published_publicly' => false, 'archived_at' => now()] as $field => $value) {
            DB::table('products')->where('id', $item->id)->update([$field => $value]);
            $visible(false);
            DB::table('products')->where('id', $item->id)->update([$field => $item->getRawOriginal($field)]);
            $visible(true);
        }
        foreach (['status' => 'suspended', 'is_public_in_directory' => false, 'assignment_ends_at' => now()->subMinute(),
            'plan_snapshot_json' => [...$shop->plan_snapshot_json, 'max_products' => '100']] as $field => $value) {
            $previous = $shop->$field;
            $shop->forceFill([$field => $value])->save();
            $visible(false);
            $this->get('/shops/'.$shop->id)->assertNotFound();
            $shop->forceFill([$field => $previous])->save();
            $visible(true);
        }
    }

    public function test_shelf_label_uses_configured_origin_stable_ids_and_current_authority(): void
    {
        $owner = User::factory()->owner()->create();
        $shop = $owner->tenant;
        $item = $this->withinTenant($shop, fn () => Product::factory()->create());
        $this->withSession(['auth_version' => $owner->session_version])->actingAs($owner);
        $details = '/shop/products/'.$item->id;
        $label = $details.'/label';
        config(['app.url' => 'http://preprod.example.test']);
        $this->getJson($label)->assertStatus(409);
        $this->get($details)->assertInertia(fn (Assert $page) => $page->where('listing.publicUrl', null));
        config(['app.url' => 'https://preprod.example.test']);
        $canonical = "https://preprod.example.test/shops/{$shop->id}/products/{$item->id}";
        $this->get($label)->assertInertia(fn (Assert $page) => $page->where('url', $canonical));
        DB::table('products')->where('id', $item->id)->update(['name' => 'Renamed', 'sku' => 'REVISED', 'selling_price_minor' => 7725]);
        $shop->update(['name' => 'Renamed shop']);
        $this->get($label)->assertInertia(fn (Assert $page) => $page->where('url', $canonical)->where('name', 'Renamed'));
        $this->get(parse_url($canonical, PHP_URL_PATH))->assertInertia(fn (Assert $page) => $page->where('product.price', '77.25'));
        $shop->update(['is_public_in_directory' => false]);
        $this->get($label)->assertNotFound();
        $this->get($details.'/preview')->assertOk();
        $this->get($details)->assertInertia(fn (Assert $page) => $page->where('listing.labelUrl', null));
        $shop->update(['is_public_in_directory' => true]);
        $cashier = User::factory()->create(['tenant_id' => $shop->id, 'role' => 'cashier']);
        $this->withSession(['auth_version' => $cashier->session_version])->actingAs($cashier)->get($label)->assertForbidden();
        $this->get($details.'/preview')->assertForbidden();
        $this->get($details)->assertInertia(fn (Assert $page) => $page->where('listing.publicUrl', null));
        $foreign = User::factory()->owner()->create();
        $this->withSession(['auth_version' => $foreign->session_version])->actingAs($foreign)->get($label)->assertNotFound();
    }
}
