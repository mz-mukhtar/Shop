<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdministrationRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\RetailLedger;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    public function index(Request $request, TenantContext $context, PlanEligibility $plans, RetailLedger $ledger): Response
    {
        Gate::authorize('shop.view');
        $tenant = Tenant::query()->findOrFail($context->requireId());

        $scope = $ledger->scope($request->user());
        $count = $plans->productCount($tenant);
        $canManage = Gate::allows('catalog.manage');
        $atLimit = $count >= $tenant->plan_snapshot_json['max_products'];

        return Inertia::render('Shop/Home', ['shop' => $tenant->only(['name', 'status']), 'expired' => $plans->expired($tenant),
            'actions' => [
                'sell' => Gate::allows('sales.view', $scope) && Gate::allows('sales.create', $scope) ? route('shop.sales.index') : null,
                'today' => Gate::any(['reports.sales', 'reports.inventory', 'reports.financial']) ? route('shop.reports.index') : null,
                'create' => $canManage && ! $atLimit ? route('shop.products.create') : null,
                'receive' => Gate::allows('inventory.receive') && Gate::allows('costs.view') ? route('shop.receipts.create') : null,
                'stock' => Gate::allows('inventory.view') ? route('shop.inventory.index') : null,
            ],
            'atProductLimit' => $canManage && $atLimit,
            'catalog' => Gate::allows('catalog.view') ? [
                'products' => $count,
                'published' => Product::query()->whereNull('archived_at')->where('is_published_publicly', true)->count(),
                'categories' => Category::query()->whereNull('archived_at')->count(),
                'url' => route('shop.products.index'),
            ] : null,
            'capacity' => Gate::allows('plans.view_assignment') ? ['products' => $count, 'product_limit' => $tenant->plan_snapshot_json['max_products'], 'staff' => $plans->staffCount($tenant), 'staff_limit' => $tenant->plan_snapshot_json['max_users']] : null]);
    }

    public function edit(TenantContext $context): Response
    {
        $tenant = Tenant::query()->select('tenants.*')->selectSub(Tenant::confirmedContactFingerprint(), 'confirmed_contact_hash')->findOrFail($context->requireId());
        Gate::authorize('update', $tenant);

        return Inertia::render('Shop/Settings', ['shop' => $tenant->only(['name', 'description', 'email', 'phone', 'address', 'working_hours', 'publish_working_hours', 'is_public_in_directory']), 'contactConfirmed' => $tenant->hasConfirmedContact(), 'canPublish' => Gate::allows('shop.publish'), 'action' => route('shop.settings.update')]);
    }

    public function update(AdministrationRequest $request, TenantContext $context, ShopAdministration $admin): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($context->requireId());
        Gate::authorize('update', $tenant);
        $admin->settings($request->user(), $tenant, $request->validated());

        return redirect()->route('shop.settings')->with('status', 'adminui.saved');
    }
}
