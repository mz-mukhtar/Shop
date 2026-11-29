<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdministrationRequest;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    private function invitations(bool $failed = false): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('staff_invitations as i')->whereColumn('i.tenant_id', 'tenants.id')
            ->where('i.role', 'owner')->where('i.status', 'pending');
        if ($failed) {
            $query->join('account_links as l', function ($join): void {
                $join->on('l.tenant_id', '=', 'i.tenant_id')->on('l.user_id', '=', 'i.user_id')
                    ->on('l.expires_at', '=', 'i.expires_at')->where('l.purpose', 'invite')->where('l.delivery_status', 'failed');
            });
        }

        return $query;
    }

    public function overview(): Response
    {
        Gate::authorize('viewAny', Tenant::class);
        $states = Tenant::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Platform/Overview', ['counts' => [
            'total' => $states->sum(), 'active' => (int) $states->get('active'), 'pending' => (int) $states->get('pending'),
            'suspended' => (int) $states->get('suspended'), 'invited' => Tenant::whereExists($this->invitations())->count(),
            'failed' => Tenant::whereExists($this->invitations(true))->count(),
            'expiring' => Tenant::where('assignment_ends_at', '>', now())->where('assignment_ends_at', '<=', now()->addDays(30))->count(),
        ]]);
    }

    public function tiers(): Response
    {
        Gate::authorize('platform.plans.manage');

        return Inertia::render('Platform/Plans', ['plans' => $this->plans()]);
    }

    public function activity(): Response
    {
        Gate::authorize('viewAny', Tenant::class);
        $events = DB::table('administration_events as e')->join('tenants as t', 't.id', '=', 'e.tenant_id')
            ->orderByDesc('e.id')->simplePaginate(25, ['e.id', 'e.event', 'e.created_at', 't.id as shop_id', 't.name as shop']);

        return Inertia::render('Platform/Activity', ['events' => $events]);
    }

    public function index(Request $request, PlanEligibility $plans): Response
    {
        Gate::authorize('viewAny', Tenant::class);
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:pending,active,suspended',
            'readiness' => 'nullable|in:owner_verified,awaiting_owner,expired_plan,invited,failed,expiring',
            'page' => 'nullable|integer|between:1,100000',
        ]);
        $verified = fn (Builder $users): Builder => $users->where('role', 'owner')->where('is_active', true)->whereNotNull('email_verified_at');
        $query = Tenant::query()->with('plan:id,name')->withExists(['users as verified_owner' => $verified]);
        if (($term = trim($filters['q'] ?? '')) !== '') {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        match ($filters['readiness'] ?? null) {
            'owner_verified' => $query->whereHas('users', $verified),
            'awaiting_owner' => $query->whereDoesntHave('users', $verified),
            'invited' => $query->whereExists($this->invitations()),
            'failed' => $query->whereExists($this->invitations(true)),
            'expiring' => $query->where('assignment_ends_at', '>', now())->where('assignment_ends_at', '<=', now()->addDays(30)),
            'expired_plan' => $query->where('assignment_ends_at', '<=', now()),
            default => null,
        };
        $shops = $query->orderBy('name')->orderBy('id')->paginate(20)->appends($filters)
            ->through(fn (Tenant $tenant): array => $tenant->only(['id', 'name', 'status']) + [
                'plan' => $tenant->plan?->name, 'plan_state' => $plans->expired($tenant) ? 'expired' : ($plans->valid($tenant) ? 'active' : 'plan_required'),
                'owner_ready' => (bool) $tenant->verified_owner, 'url' => route('platform.shops.show', $tenant),
            ]);

        return Inertia::render('Platform/Shops', ['shops' => $shops, 'filters' => $filters]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Tenant::class);

        return Inertia::render('Platform/CreateShop', ['plans' => $this->plans(), 'operationKey' => (string) Str::uuid()]);
    }

    public function store(AdministrationRequest $request, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('create', Tenant::class);
        $tenant = $admin->provision($request->user(), $request->validated());

        return redirect()->route('platform.shops.show', $tenant)->with('status', 'adminui.saved');
    }

    public function show(Request $request, Tenant $tenant, ShopAdministration $admin, PlanEligibility $plans): Response
    {
        Gate::authorize('view', $tenant);
        $admin->audit($request->user(), $tenant, 'platform.shop_viewed');
        $owners = User::query()->where('tenant_id', $tenant->id)->where('role', 'owner')->get(['id', 'name', 'email', 'email_verified_at', 'is_active']);
        $invitation = DB::table('staff_invitations')->where('tenant_id', $tenant->id)->where('role', 'owner')->latest('id')->first(['user_id', 'status', 'expires_at']);
        if ($invitation) {
            $invited = $owners->firstWhere('id', $invitation->user_id);
            $invitation->delivery = $invitation->status === 'pending' && $invited
                ? DB::table('account_links')->where('user_id', $invited->id)->where('tenant_id', $tenant->id)
                    ->where('role', 'owner')->where('purpose', 'invite')->where('expires_at', $invitation->expires_at)->value('delivery_status')
                : null;
            $invitation->expired = $invitation->status === 'pending' && now()->greaterThanOrEqualTo($invitation->expires_at);
            $invitation->can_resend = $invited && ! $invited->is_active && $invitation->status !== 'accepted'
                && $tenant->status !== 'suspended' && $plans->valid($tenant)
                && ((! $invitation->expired && $invitation->status === 'pending') || $plans->staffCount($tenant) < $tenant->plan_snapshot_json['max_users']);
            $invitation->can_cancel = $invited && ! $invited->is_active && $invitation->status === 'pending';
        }
        $events = DB::table('administration_events')->where('tenant_id', $tenant->id)->orderByDesc('id')->limit(30)->get(['event', 'actor_id', 'subject_user_id', 'details', 'created_at']);

        $assignmentIds = $events->where('event', 'plan.assigned')->flatMap(function ($event): array {
            $details = json_decode($event->details, true) ?? [];

            return [$details['before']['plan_id'] ?? null, $details['after']['plan_id'] ?? null];
        })->filter()->unique();

        return Inertia::render('Platform/ShopDetail', [
            'historicalPlans' => SubscriptionPlan::whereKey($assignmentIds)->pluck('name', 'id'),
            'shop' => ['assigned_plan' => $tenant->plan?->name, 'legacy_plan' => $tenant->plan && ! $tenant->plan->isOffered(), ...$tenant->only(['id', 'name', 'slug', 'status', 'plan_id', 'plan_snapshot_json', 'assignment_starts_at']), 'assignment_ends_at' => $tenant->assignment_ends_at?->format('Y-m-d\TH:i')],
            'readiness' => ['plan' => $plans->valid($tenant), 'expired' => $plans->expired($tenant),
                'owner' => $owners->contains(fn (User $owner): bool => $owner->is_active && $owner->hasVerifiedEmail())],
            'owners' => $owners->map(fn (User $owner): array => ['name' => $owner->name, 'email' => $owner->email, 'active' => $owner->is_active, 'verified' => $owner->hasVerifiedEmail()]),
            'invitation' => $invitation, 'events' => $events, 'plans' => $this->plans(),
            'actions' => ['status' => route('platform.shops.status', $tenant), 'plan' => route('platform.shops.plan', $tenant), 'invitation' => route('platform.shops.invitation', $tenant)],
        ]);
    }

    public function status(AdministrationRequest $request, Tenant $tenant, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('view', $tenant);
        $admin->status($request->user(), $tenant, $request->validated('status'));

        return redirect()->route('platform.shops.show', $tenant)->with('status', 'adminui.saved');
    }

    public function plan(AdministrationRequest $request, Tenant $tenant, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('platform.plans.manage');
        $admin->assignPlan($request->user(), $tenant, (int) $request->validated('plan_id'), $request->validated('ends_at'));

        return redirect()->route('platform.shops.show', $tenant)->with('status', 'adminui.saved');
    }

    public function invitation(AdministrationRequest $request, Tenant $tenant, ShopAdministration $admin): RedirectResponse
    {
        Gate::authorize('view', $tenant);
        $id = DB::table('staff_invitations')->where('tenant_id', $tenant->id)->where('role', 'owner')->latest('id')->value('user_id');
        $owner = User::query()->findOrFail($id);
        $admin->invitation($request->user(), $tenant, $owner, $request->validated('action'));

        return redirect()->route('platform.shops.show', $tenant)->with('status', 'adminui.saved');
    }

    /** @return array<int, array<string, mixed>> */
    private function plans(): array
    {
        return SubscriptionPlan::offered()
            ->map(fn (SubscriptionPlan $plan) => $plan->only(['id', 'slug', 'name', 'price_monthly', 'max_users', 'max_products']) + [
                'receiving' => ($plan->features_json['inventory_batches'] ?? false) === true,
                'sales' => ($plan->features_json['walk_in_pos'] ?? false) === true,
            ])->all();
    }
}
