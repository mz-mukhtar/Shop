<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function login(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version' => $user->session_version]);
    }

    public function test_only_canonical_tiers_are_offered_while_existing_assignments_survive_reseeding(): void
    {
        $old = SubscriptionPlan::factory()->create(['name' => 'Basic 7']);
        $shop = Tenant::factory()->create(['plan_id' => $old->id]);
        $snapshot = $shop->plan_snapshot_json;
        $this->seed(SubscriptionPlanSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
        $this->assertSame(['Basic', 'Standard', 'Business'], SubscriptionPlan::offered()->pluck('name')->all());
        $actor = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $this->login($actor)->get('/platform/shops/'.$shop->id)->assertInertia(fn (Assert $page) => $page
            ->where('shop.assigned_plan', 'Basic 7')->where('shop.legacy_plan', true)->has('plans', 3));
        $this->postJson('/platform/shops/'.$shop->id.'/plan', ['plan_id' => $old->id, 'current_password' => 'password'])->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        SubscriptionPlan::where('slug', 'standard')->update(['max_users' => 1]);
        $this->get('/platform/plans')->assertInertia(fn (Assert $page) => $page->has('plans', 2)->where('plans.1.slug', 'business'));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('plans', 2));
        $this->assertSame($snapshot, $shop->fresh()->plan_snapshot_json);
        $this->assertSame($old->id, $shop->fresh()->plan_id);
    }

    public function test_wizard_reauthenticates_and_provisions_distinct_identifiers_for_matching_names(): void
    {
        Mail::fake();
        $admin = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $plan = SubscriptionPlan::create(SubscriptionPlan::TIERS[0]);
        $data = ['operation_key' => (string) Str::uuid(), 'name' => 'አዲስ ገበያ', 'address' => 'Piassa', 'owner_name' => 'Fixture Owner', 'owner_email' => 'first@example.test', 'plan_id' => $plan->id];
        $this->login($admin)->postJson('/platform/shops', $data + ['current_password' => 'wrong'])->assertJsonValidationErrors('current_password');
        $this->assertDatabaseCount('shop_provisionings', 0);
        $this->post('/platform/shops', $data + ['current_password' => 'password'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/platform/shops', $data + ['current_password' => 'password'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/platform/shops', [...$data, 'operation_key' => (string) Str::uuid(), 'owner_email' => 'second@example.test', 'current_password' => 'password'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(2, Tenant::where('name', $data['name'])->where('address', 'Piassa')->distinct()->pluck('slug'));
        $this->assertDatabaseCount('staff_invitations', 2);
    }

    public function test_platform_landing_and_filtered_counts_do_not_include_private_shop_records(): void
    {
        $admin = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        Tenant::factory()->create(['assignment_ends_at' => now()->addDays(3)]);
        Tenant::factory()->create(['status' => 'suspended', 'assignment_ends_at' => now()->subDay()]);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/platform');
        $this->get('/platform')->assertInertia(fn (Assert $page) => $page->component('Platform/Overview')
            ->where('counts.total', 2)->where('counts.active', 1)->where('counts.suspended', 1)->where('counts.expiring', 1)->missing('sales')->missing('customers'));
        $this->get('/platform/shops?readiness=expiring')->assertInertia(fn (Assert $page) => $page->has('shops.data', 1));
        $this->get('/platform/activity')->assertOk();
        $this->get('/shop/sales')->assertForbidden();
    }

    public function test_shift_and_owner_dashboards_have_distinct_authorized_props_and_destinations(): void
    {
        $owner = User::factory()->owner()->create();
        $cashier = User::factory()->create(['tenant_id' => $owner->tenant_id]);
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect('/shop');
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->component('Shop/Home')->where('setup', true)->where('metrics.sale_count', 0)->where('metrics.net_sales', 0));
        $this->post('/logout');
        $this->withSession(['url.intended' => url('/shop/sales')])->post('/login', ['email' => $cashier->email, 'password' => 'password'])->assertRedirect('/shop/sales');
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->component('Shop/Shift')->where('open', false)->where('freeTill', false)->has('receipts', 0)->missing('metrics')->missing('cost')->missing('capacity'));
        $this->get('/platform')->assertForbidden();
        $this->get('/shop/reports')->assertForbidden();
    }
}
