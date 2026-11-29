<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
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

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(
                ['slug' => $plan['slug']],
                $plan,
            );
        }
    }
}
