<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@ethionext.et'],
            [
                'tenant_id' => null,
                'name' => 'EthioNext Super Admin',
                'username' => 'admin',
                'phone' => '+251 900 000 000',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_otp_verified' => true,
                'role' => UserRole::SuperAdmin->value,
            ],
        );

        $this->call([
            SubscriptionPlanSeeder::class,
            DemoShopSeeder::class,
        ]);

        $this->assignPlans();
    }

    /**
     * Match each demo shop to the most appropriate subscription plan.
     */
    private function assignPlans(): void
    {
        $basic = SubscriptionPlan::query()->where('slug', 'basic')->first();
        $standard = SubscriptionPlan::query()->where('slug', 'standard')->first();

        User::query()->where('username', 'abdi')->first()?->tenant?->update([
            'plan_id' => $standard?->id,
        ]);

        User::query()->where('username', 'selam')->first()?->tenant?->update([
            'plan_id' => $basic?->id,
        ]);
    }
}
