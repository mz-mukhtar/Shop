<?php

namespace App\Services;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use App\Support\Capabilities;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ShopAdministration
{
    public const STAFF_ROLES = ['manager', 'cashier', 'storekeeper', 'accountant'];

    public function __construct(private Capabilities $access, private PlanEligibility $plans, private TenantContext $context, private AccountLinks $links) {}

    /** @param array<string, mixed> $data */
    public function provision(User $actor, array $data): Tenant
    {
        abort_unless($this->access->allows($actor, 'platform.tenants.manage'), 403);
        $payload = $data;
        unset($payload['operation_key'], $payload['current_password']);
        ksort($payload);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($actor, $data, $hash): Tenant {
                DB::table('shop_provisionings')->insertOrIgnore(['operation_key' => $data['operation_key'], 'payload_hash' => $hash, 'actor_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
                $operation = DB::table('shop_provisionings')->where('operation_key', $data['operation_key'])->lockForUpdate()->first();
                abort_unless((int) $operation->actor_id === (int) $actor->id && hash_equals($operation->payload_hash, $hash), 409, 'adminui.conflict');
                User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->access->allows($actor, 'platform.tenants.manage'), 403);
                if ($operation->tenant_id !== null) {
                    return Tenant::query()->findOrFail($operation->tenant_id);
                }
                abort_if(User::query()->whereRaw('LOWER(email) = ?', [$data['owner_email']])->exists(), 409, 'adminui.email_taken');
                $plan = SubscriptionPlan::query()->whereKey($data['plan_id'])->lockForUpdate()->firstOrFail();
                abort_unless($plan->isOffered(), 409, 'adminui.plan_required');
                $slug = $data['slug'] ?? null;
                if (! $slug) {
                    $base = substr(Str::slug($data['name']) ?: 'shop', 0, 60);
                    $slug = rtrim($base, '-').'-'.strtolower($data['operation_key']);
                    while (Tenant::where('slug', $slug)->exists()) {
                        $slug = rtrim($base, '-').'-'.Str::uuid();
                    }
                }
                $tenant = Tenant::query()->create(['name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?? null, 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'address' => $data['address'] ?? null, 'status' => 'pending', 'is_public_in_directory' => false]);
                $this->assign($actor, $tenant, $plan, $data['ends_at'] ?? null);
                $owner = new User;
                $owner->forceFill(['name' => $data['owner_name'], 'email' => $data['owner_email'], 'tenant_id' => $tenant->id, 'role' => 'owner', 'password' => Str::random(80), 'is_active' => false, 'session_version' => 1, 'is_platform_admin' => false]);
                $owner->save();
                $id = $this->newInvitation($actor, $tenant, $owner);
                DB::table('shop_provisionings')->where('operation_key', $data['operation_key'])->update(['tenant_id' => $tenant->id]);
                $this->audit($actor, $tenant, 'shop.provisioned', ['owner_id' => $owner->id], $owner);
                DB::afterCommit(fn () => $this->links->sendInvitation($id));

                return $tenant;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['owner_email' => 'adminui.conflict']);
        }
    }

    public function assignPlan(User $actor, Tenant $tenant, int $planId, ?string $endsAt): void
    {
        DB::transaction(function () use ($actor, $tenant, $planId, $endsAt): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->allows($actor, 'platform.plans.manage'), 403);
            $plan = SubscriptionPlan::query()->whereKey($planId)->lockForUpdate()->firstOrFail();
            abort_unless($plan->isOffered(), 409, 'adminui.plan_required');
            $this->assign($actor, $tenant, $plan, $endsAt);
        }, 3);
    }

    private function assign(User $actor, Tenant $tenant, SubscriptionPlan $plan, ?string $endsAt): void
    {
        $before = ['plan_id' => $tenant->plan_id, 'snapshot' => $tenant->plan_snapshot_json, 'ends_at' => $tenant->assignment_ends_at?->toIso8601String()];
        $tenant->forceFill(['plan_id' => $plan->id, 'plan_snapshot_json' => $this->plans->snapshot($plan), 'assignment_starts_at' => now(), 'assignment_ends_at' => $endsAt])->save();
        $this->audit($actor, $tenant, 'plan.assigned', ['before' => $before, 'after' => ['plan_id' => $plan->id, 'snapshot' => $tenant->plan_snapshot_json, 'ends_at' => $endsAt]]);
    }

    public function status(User $actor, Tenant $tenant, string $status): void
    {
        abort_unless(in_array($status, ['active', 'suspended'], true), 422);
        DB::transaction(function () use ($actor, $tenant, $status): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->allows($actor, 'platform.tenants.manage'), 403);
            if ($tenant->status === $status) {
                return;
            }
            if ($status === 'active') {
                abort_unless($this->plans->valid($tenant), 409, 'adminui.plan_required');
                abort_unless(User::query()->where('tenant_id', $tenant->id)->where('role', 'owner')->where('is_active', true)->whereNotNull('email_verified_at')->exists(), 409, 'adminui.owner_required');
            }
            $before = $tenant->status;
            $tenant->status = $status;
            $tenant->save();
            $this->audit($actor, $tenant, 'shop.status', ['before' => $before, 'after' => $status]);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function invite(User $actor, Tenant $tenant, array $data): void
    {
        DB::transaction(function () use ($actor, $tenant, $data): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->allows($actor, 'staff.manage', $tenant), 403);
            abort_unless(in_array($data['role'], self::STAFF_ROLES, true), 403);
            $this->plans->assertStaffCapacity($tenant);
            abort_if(User::query()->whereRaw('LOWER(email) = ?', [$data['email']])->exists(), 409, 'adminui.email_taken');
            $user = new User;
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'tenant_id' => $tenant->id, 'role' => $data['role'], 'password' => Str::random(80), 'is_active' => false, 'session_version' => 1, 'is_platform_admin' => false]);
            $user->save();
            $id = $this->newInvitation($actor, $tenant, $user);
            DB::afterCommit(fn () => $this->links->sendInvitation($id));
        }, 3);
    }

    private function newInvitation(User $actor, Tenant $tenant, User $user): int
    {
        $id = DB::table('staff_invitations')->insertGetId(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'created_by' => $actor->id, 'email' => $user->email, 'role' => $user->role, 'status' => 'pending', 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($actor, $tenant, 'staff.invited', ['role' => $user->role], $user);

        return $id;
    }

    public function invitation(User $actor, Tenant $tenant, User $target, string $action): void
    {
        abort_unless(in_array($action, ['resend', 'cancel'], true), 422);
        DB::transaction(function () use ($actor, $tenant, $target, $action): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $users = User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $users->get($target->id);
            abort_unless($target && (int) $target->tenant_id === (int) $tenant->id, 404);
            $platform = $this->access->allows($actor, 'platform.tenants.manage') && $target->role === 'owner';
            abort_unless($platform || $this->access->allows($actor, 'staff.manage', $target), 403);
            $invitation = DB::table('staff_invitations')->where('tenant_id', $tenant->id)->where('user_id', $target->id)->lockForUpdate()->first();
            abort_unless($invitation && $invitation->status !== 'accepted' && ! $target->is_active, 409, 'adminui.conflict');
            if ($action === 'cancel') {
                if ($invitation->status === 'cancelled') {
                    return;
                }
                $target->forceFill(['session_version' => $target->session_version + 1])->save();
                DB::table('staff_invitations')->where('id', $invitation->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            } else {
                abort_unless(in_array($tenant->status, ['pending', 'active'], true) && $this->plans->valid($tenant), 409, 'adminui.plan_required');
                if ($invitation->status !== 'pending' || now()->greaterThanOrEqualTo($invitation->expires_at)) {
                    $this->plans->assertStaffCapacity($tenant);
                }
                DB::table('staff_invitations')->where('id', $invitation->id)->update(['status' => 'pending', 'cancelled_at' => null, 'created_by' => $actor->id, 'expires_at' => now()->addHour(), 'updated_at' => now()]);
                DB::afterCommit(fn () => $this->links->sendInvitation($invitation->id));
            }
            $this->audit($actor, $tenant, 'invitation.'.$action, ['invitation_id' => $invitation->id], $target);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function updateStaff(User $actor, Tenant $tenant, User $target, array $data): void
    {
        DB::transaction(function () use ($actor, $tenant, $target, $data): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $users = User::query()->where('tenant_id', $tenant->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $users->get($target->id);
            abort_unless($target && ! $target->is_platform_admin && $target->role !== 'super_admin', 404);
            abort_unless($this->access->allows($actor, 'staff.manage', $target), 403);
            $role = $data['role'] ?? $target->role;
            abort_if($role !== $target->role && ((int) $target->id === (int) $actor->id || $target->role === 'owner' || ! in_array($role, self::STAFF_ROLES, true)), 403);
            if ($role !== $target->role) {
                abort_unless(DB::table('staff_invitations')->where('user_id', $target->id)->where('status', 'accepted')->exists(), 409, 'adminui.invitation_required');
            }
            $active = (bool) ($data['is_active'] ?? $target->is_active);
            if ($active && ! $target->is_active) {
                abort_unless(DB::table('staff_invitations')->where('user_id', $target->id)->where('status', 'accepted')->exists(), 409, 'adminui.invitation_required');
                $this->plans->assertStaffCapacity($tenant);
            }
            if ($target->role === 'owner' && $target->is_active && $target->hasVerifiedEmail() && ! $active) {
                abort_if($users->filter(fn (User $user): bool => $user->role === 'owner' && $user->is_active && $user->hasVerifiedEmail())->count() <= 1, 409, 'adminui.last_owner');
            }
            $before = ['role' => $target->role, 'is_active' => $target->is_active];
            $target->name = $data['name'] ?? $target->name;
            $target->phone = $data['phone'] ?? $target->phone;
            $target->role = $role;
            $target->is_active = $active;
            if (array_key_exists('denied', $data)) {
                abort_unless($this->access->allows($actor, 'staff.roles.manage', $target) && $this->plans->feature($tenant, 'role_permissions'), 403);
                abort_if((int) $actor->id === (int) $target->id || $target->role === 'owner', 403);
                $target->permissions_json = ['schema_version' => 1, 'denied' => $data['denied']];
            }
            $target->save();
            $this->audit($actor, $tenant, 'staff.updated', ['before' => $before, 'after' => ['role' => $role, 'is_active' => $active]], $target);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function settings(User $actor, Tenant $tenant, array $data): void
    {
        DB::transaction(function () use ($actor, $tenant, $data): void {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->allows($actor, 'shop.settings.update', $tenant), 403);
            if (array_key_exists('is_public_in_directory', $data) || array_key_exists('publish_working_hours', $data) || array_key_exists('confirm_public_contact', $data)) {
                abort_unless($this->access->allows($actor, 'shop.publish', $tenant), 403);
            }
            $safe = array_intersect_key($data, array_flip(['name', 'description', 'email', 'phone', 'address', 'working_hours', 'publish_working_hours', 'is_public_in_directory']));
            $tenant->fill($safe);
            if (array_key_exists('confirm_public_contact', $data) || $tenant->isDirty(['phone', 'email'])) {
                $confirmed = (bool) ($data['confirm_public_contact'] ?? false);
                $safe['confirm_public_contact'] = $confirmed;
                if ($confirmed) {
                    DB::table('public_shop_contacts')->updateOrInsert(['tenant_id' => $tenant->id], ['fingerprint' => $tenant->contactHash()]);
                } else {
                    DB::table('public_shop_contacts')->where('tenant_id', $tenant->id)->delete();
                }
            }
            $tenant->save();
            $this->audit($actor, $tenant, 'shop.settings', ['fields' => array_keys($safe)]);
        }, 3);
    }

    /** @param array<string, mixed> $details */
    public function audit(User $actor, ?Tenant $tenant, string $event, array $details = [], ?User $subject = null): void
    {
        DB::table('administration_events')->insert(['tenant_id' => $tenant?->id, 'actor_id' => $actor->id, 'subject_user_id' => $subject?->id, 'event' => $event, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
