<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdministrationRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(TenantContext $context, PlanEligibility $plans): Response
    {
        Gate::authorize('staff.view');
        $tenant = Tenant::query()->findOrFail($context->requireId());
        $staff = User::query()->where('tenant_id', $tenant->id)->where('role', '!=', 'super_admin')->orderBy('id')->paginate(20, ['id', 'name', 'email', 'phone', 'role', 'is_active', 'email_verified_at', 'permissions_json']);
        $invitations = DB::table('staff_invitations')->where('tenant_id', $tenant->id)->whereIn('user_id', $staff->pluck('id'))->get()->keyBy('user_id');
        $deliveries = DB::table('account_links')->where('purpose', 'invite')->whereIn('user_id', $staff->pluck('id'))->pluck('delivery_status', 'user_id');
        $canViewRestrictions = Gate::allows('staff.roles.manage');
        $staff->through(function (User $user) use ($invitations, $deliveries, $canViewRestrictions): array {
            $invitation = $invitations->get($user->id);

            return $user->only(['id', 'name', 'email', 'phone', 'role', 'is_active']) + ($canViewRestrictions ? ['denied' => is_array($user->permissions_json['denied'] ?? null) ? $user->permissions_json['denied'] : []] : []) + ['verified' => $user->hasVerifiedEmail(), 'invitation' => $invitation?->status, 'invitation_expired' => $invitation && now()->greaterThanOrEqualTo($invitation->expires_at), 'delivery' => $deliveries->get($user->id), 'updateUrl' => route('shop.staff.update', $user), 'invitationUrl' => route('shop.staff.invitation', $user)];
        });

        return Inertia::render('Shop/Staff', ['staff' => $staff, 'roles' => ShopAdministration::STAFF_ROLES, 'capacity' => Gate::allows('plans.view_assignment') ? ['used' => $plans->staffCount($tenant), 'limit' => $tenant->plan_snapshot_json['max_users']] : null, 'canManage' => Gate::allows('staff.manage'), 'canRestrict' => $canViewRestrictions && $plans->feature($tenant, 'role_permissions'), 'action' => route('shop.staff.store')]);
    }

    public function store(AdministrationRequest $request, TenantContext $context, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('staff.manage');
        $admin->invite($request->user(), Tenant::query()->findOrFail($context->requireId()), $request->validated());

        return redirect()->route('shop.staff.index')->with('status', 'adminui.saved');
    }

    public function update(AdministrationRequest $request, User $staff, TenantContext $context, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('update', $staff);
        $admin->updateStaff($request->user(), Tenant::query()->findOrFail($context->requireId()), $staff, $request->validated());

        return redirect()->route('shop.staff.index')->with('status', 'adminui.saved');
    }

    public function invitation(AdministrationRequest $request, User $staff, TenantContext $context, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('update', $staff);
        $admin->invitation($request->user(), Tenant::query()->findOrFail($context->requireId()), $staff, $request->validated('action'));

        return redirect()->route('shop.staff.index')->with('status', 'adminui.saved');
    }
}
