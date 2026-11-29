<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ShopAdministration;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class ReferencePlanTradingTest extends TestCase
{
    use BuildsCashSales, LazilyRefreshDatabase;

    public function test_each_new_reference_assignment_can_receive_and_sell_proven_stock(): void
    {
        Mail::fake();
        $this->seed(SubscriptionPlanSeeder::class);
        $admin = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $administration = app(ShopAdministration::class);
        foreach (['basic', 'standard', 'business'] as $slug) {
            $plan = SubscriptionPlan::where('slug', $slug)->sole();
            $shop = $administration->provision($admin, ['name' => 'Coffee '.$slug, 'slug' => 'coffee-'.$slug, 'owner_name' => 'Owner', 'owner_email' => $slug.'@example.test', 'plan_id' => $plan->id, 'operation_key' => (string) Str::uuid()]);
            $owner = User::where('tenant_id', $shop->id)->sole();
            $owner->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
            $administration->status($admin, $shop, 'active');
            $owner->refresh();
            $product = $this->stock($owner);
            $session = $this->open($owner, $owner);
            $cart = ['session' => $session, 'lines' => [['product_id' => $product->id, 'unit' => 'pcs', 'quantity' => '1']]];
            $quote = $this->postJson('/shop/sales/quote', $cart)->assertOk()->json('token');
            $this->postJson('/shop/sales/checkout', $cart + ['token' => $quote, 'tender' => '100', 'operation_key' => (string) Str::uuid()])->assertOk();
            $this->assertDatabaseHas('sales', ['tenant_id' => $shop->id, 'total_minor' => 10000]);
        }
    }
}
