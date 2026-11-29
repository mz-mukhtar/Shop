<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Capabilities
{
    public const ROLES = [
        'shop.view' => ['super_admin', 'owner', 'manager', 'cashier', 'storekeeper', 'accountant'],
        'shop.settings.update' => ['owner'],
        'shop.publish' => ['owner'],
        'staff.view' => ['owner', 'manager'],
        'staff.manage' => ['owner'],
        'staff.roles.manage' => ['owner'],
        'catalog.view' => ['owner', 'manager', 'cashier', 'storekeeper', 'accountant'],
        'catalog.manage' => ['owner', 'manager'],
        'catalog.publish' => ['owner', 'manager'],
        'catalog.import' => ['owner', 'manager'],
        'costs.view' => ['owner', 'manager', 'storekeeper', 'accountant'],
        'suppliers.view' => ['owner', 'manager', 'storekeeper', 'accountant'],
        'suppliers.manage' => ['owner', 'manager', 'storekeeper'],
        'inventory.view' => ['owner', 'manager', 'cashier', 'storekeeper', 'accountant'],
        'inventory.receive' => ['owner', 'manager', 'storekeeper'],
        'inventory.adjust.propose' => ['owner', 'manager', 'storekeeper'],
        'inventory.adjust.approve' => ['owner', 'manager'],
        'costs.correct' => ['owner'],
        'sales.create' => ['owner', 'manager', 'cashier'],
        'sales.view' => ['owner', 'manager', 'cashier', 'accountant'],
        'sales.override' => ['owner', 'manager'],
        'sales.below_cost' => ['owner'],
        'sales.refund' => ['owner', 'manager'],
        'sales.delegated_refund' => ['storekeeper'],
        'cash.session.open_close' => ['owner', 'manager', 'cashier'],
        'cash.entries.view' => ['owner', 'manager', 'cashier', 'accountant'],
        'cash.tills.manage' => ['owner'],
        'cash.move' => ['owner', 'manager'],
        'cash.review' => ['owner', 'accountant'],
        'customers.view' => ['owner', 'manager', 'cashier', 'accountant'],
        'customers.manage' => ['owner', 'manager', 'cashier', 'accountant'],
        'customers.export' => ['owner', 'accountant'],
        'expenses.view' => ['owner', 'manager', 'accountant'],
        'expenses.record' => ['owner', 'manager', 'accountant'],
        'expenses.reverse' => ['owner', 'accountant'],
        'reports.sales' => ['owner', 'manager', 'accountant'],
        'reports.financial' => ['owner', 'accountant'],
        'reports.inventory' => ['owner', 'manager', 'storekeeper', 'accountant'],
        'reports.export' => ['owner', 'manager', 'accountant'],
        'plans.view_assignment' => ['super_admin', 'owner'],
        'platform.tenants.manage' => ['super_admin'],
        'platform.plans.manage' => ['super_admin'],
        'platform.config.manage' => ['super_admin'],
        'platform.audit.view' => ['super_admin'],
    ];

    private const OWN = [
        'sales.view' => ['cashier'],
        'cash.session.open_close' => ['cashier'],
        'cash.entries.view' => ['cashier'],
    ];

    public function __construct(private TenantContext $context, private PlanEligibility $plans) {}

    public function platform(User $actor): bool
    {
        $user = User::query()->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->lockForUpdate())->find($actor->id);

        return $user && $user->is_active && $user->hasVerifiedEmail() && $user->role === 'super_admin'
            && $user->tenant_id === null && $user->is_platform_admin;
    }

    public function allows(User $actor, string $capability, ?Model $resource = null, bool $reconcileCash = false): bool
    {
        $user = User::query()->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->lockForUpdate())->find($actor->id);
        if (! $user || ! $user->is_active || ! $user->hasVerifiedEmail() || ! isset(self::ROLES[$capability])) {
            return false;
        }
        if (str_starts_with($capability, 'platform.')) {
            return $this->platform($user);
        }
        if ($capability === 'plans.view_assignment' && $this->platform($user)) {
            return true;
        }
        if ($user->role === 'super_admin' || ! in_array($user->role, self::ROLES[$capability], true)
            || $user->tenant_id === null || $this->context->get() !== (int) $user->tenant_id) {
            return false;
        }
        $tenant = Tenant::query()->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->lockForUpdate())->find($user->tenant_id);
        if (! $tenant || $tenant->status !== 'active' || ! $this->plans->valid($tenant, true)) {
            return false;
        }
        if ($resource !== null) {
            $tenantId = $resource instanceof Tenant ? $resource->id : $resource->getAttribute('tenant_id');
            if ((int) $tenantId !== (int) $tenant->id) {
                return false;
            }
        }
        if (in_array($user->role, self::OWN[$capability] ?? [], true)
            && ($resource === null || (int) ($resource->getAttribute('user_id') ?? $resource->getAttribute('cashier_id')) !== (int) $user->id)) {
            return false;
        }
        $permissions = $user->permissions_json;
        if ($permissions !== null && (! is_array($permissions) || ($permissions['schema_version'] ?? null) !== 1
            || ! is_array($permissions['denied'] ?? null) || ! array_is_list($permissions['denied'])
            || array_diff(array_keys($permissions), ['schema_version', 'denied']) !== [])) {
            return false;
        }
        foreach ($permissions['denied'] ?? [] as $denied) {
            if (! is_string($denied) || ! isset(self::ROLES[$denied]) || str_starts_with($denied, 'platform.') || $denied === $capability || ($capability === 'sales.delegated_refund' && $denied === 'sales.refund')) {
                return false;
            }
        }
        if ($capability === 'sales.delegated_refund') {
            $event = DB::table('return_settings_events')->where('tenant_id', $tenant->id)->latest('id')->value('selected');
            if (! $event || ! in_array($user->id, json_decode($event, true, flags: JSON_THROW_ON_ERROR)['staff'], true)) {
                return false;
            }
        }
        if ($this->plans->expired($tenant)) {
            if ($reconcileCash && in_array($capability, ['sales.refund', 'sales.delegated_refund'], true)) {
                return ($tenant->plan_snapshot_json['features']['walk_in_pos'] ?? false) === true;
            }
            if ($reconcileCash && in_array($capability, ['cash.session.open_close', 'cash.entries.view', 'cash.review'], true)) {
                return true;
            }

            return in_array($user->role, ['owner', 'accountant'], true)
                && (in_array($capability, ['costs.view', 'customers.export', 'shop.view', 'staff.view', 'catalog.view', 'suppliers.view', 'inventory.view', 'sales.view', 'customers.view', 'expenses.view', 'cash.entries.view', 'plans.view_assignment'], true)
                || str_starts_with($capability, 'reports.'));
        }
        $feature = match (true) {
            $capability === 'shop.publish' || $capability === 'catalog.publish' => 'live_showcase',
            str_starts_with($capability, 'sales.') || str_starts_with($capability, 'cash.') || $capability === 'reports.sales' => 'walk_in_pos',
            str_starts_with($capability, 'inventory.') && $capability !== 'inventory.view', $capability === 'reports.inventory' => 'inventory_batches',
            str_starts_with($capability, 'expenses.') || $capability === 'reports.financial' => 'expenses',
            default => null,
        };

        return $feature === null || $this->plans->feature($tenant, $feature);
    }
}
