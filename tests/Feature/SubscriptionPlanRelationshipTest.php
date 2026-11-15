<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionPlanRelationshipTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_forward_and_inverse_plan_relationships_use_the_existing_plan_id(): void
    {
        $first = SubscriptionPlan::factory()->create();
        $second = SubscriptionPlan::factory()->create();
        $shop = Tenant::factory()->create(['plan_id' => $first->id]);
        Tenant::factory()->create(['plan_id' => $second->id]);
        $unassigned = Tenant::factory()->create(['plan_id' => null]);

        $this->assertSame([$shop->id], $first->tenants()->pluck('id')->all());
        $this->assertSame($first->id, $shop->plan->id);
        $this->assertNull($unassigned->plan);
    }
}
