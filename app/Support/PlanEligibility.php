<?php

namespace App\Support;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class PlanEligibility
{
    public const FEATURES = ['live_showcase', 'walk_in_pos', 'multi_language', 'inventory_batches', 'expenses', 'multi_branch', 'role_permissions', 'api_access'];

    /** @return array{schema_version: int, max_users: int, max_products: int, features: array<string, bool>} */
    public function snapshot(SubscriptionPlan $plan): array
    {
        abort_unless(is_numeric($plan->max_users) && is_numeric($plan->max_products) && (int) $plan->max_users >= 0 && (int) $plan->max_products >= 0, 409, 'adminui.plan_required');
        $features = [];
        foreach (self::FEATURES as $name) {
            $features[$name] = ($plan->features_json[$name] ?? false) === true;
        }

        return ['schema_version' => 1, 'max_users' => (int) $plan->max_users, 'max_products' => (int) $plan->max_products, 'features' => $features];
    }

    public function valid(Tenant $tenant, bool $allowExpired = false): bool
    {
        $snapshot = $tenant->plan_snapshot_json;
        if ($tenant->plan_id === null || ! is_array($snapshot) || ($snapshot['schema_version'] ?? null) !== 1
            || ! is_int($snapshot['max_users'] ?? null) || $snapshot['max_users'] < 0
            || ! is_int($snapshot['max_products'] ?? null) || $snapshot['max_products'] < 0
            || ! is_array($snapshot['features'] ?? null) || $tenant->assignment_starts_at === null
            || now()->lessThan($tenant->assignment_starts_at)) {
            return false;
        }
        foreach ($snapshot['features'] as $name => $value) {
            if (! in_array($name, self::FEATURES, true) || ! is_bool($value)) {
                return false;
            }
        }

        return $allowExpired || ! $this->expired($tenant);
    }

    public function expired(Tenant $tenant): bool
    {
        return $tenant->assignment_ends_at !== null && now()->greaterThanOrEqualTo($tenant->assignment_ends_at);
    }

    public function feature(Tenant $tenant, string $feature): bool
    {
        return $this->valid($tenant) && in_array($feature, self::FEATURES, true)
            && ($tenant->plan_snapshot_json['features'][$feature] ?? false) === true;
    }

    public function staffCount(Tenant $tenant): int
    {
        $active = DB::table('users')->where('tenant_id', $tenant->id)->where('is_active', true)->where('role', '!=', 'super_admin')->count();
        $reserved = DB::table('staff_invitations as invitation')->join('users as account', 'account.id', '=', 'invitation.user_id')
            ->where('invitation.tenant_id', $tenant->id)->whereColumn('account.tenant_id', 'invitation.tenant_id')
            ->where('invitation.status', 'pending')->where('invitation.expires_at', '>', now())->where('account.is_active', false)->count();

        return $active + $reserved;
    }

    public function assertStaffCapacity(Tenant $tenant): void
    {
        abort_unless($this->valid($tenant), 409, 'adminui.plan_required');
        abort_if($this->staffCount($tenant) >= $tenant->plan_snapshot_json['max_users'], 409, 'adminui.capacity');
    }

    public function productCount(Tenant $tenant): int
    {
        return DB::table('products')->where('tenant_id', $tenant->id)->count();
    }

    public function assertProductCapacity(Tenant $tenant, int $additional = 1): void
    {
        abort_unless($this->valid($tenant) && $additional >= 0, 409, 'adminui.plan_required');
        abort_if($this->productCount($tenant) + $additional > $tenant->plan_snapshot_json['max_products'], 409, 'catalogui.capacity');
    }
}
