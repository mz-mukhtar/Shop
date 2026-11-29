<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $plan = DB::table('subscription_plans')->where('slug', 'basic')->lockForUpdate()->first();
            if (! $plan) {
                return;
            }
            $features = json_decode($plan->features_json, true, flags: JSON_THROW_ON_ERROR);
            if (($features['walk_in_pos'] ?? false) === true) {
                $features['inventory_batches'] = true;
                DB::table('subscription_plans')->where('id', $plan->id)->update(['features_json' => json_encode($features, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Review the commercial entitlement before changing the reference plan.');
    }
};
