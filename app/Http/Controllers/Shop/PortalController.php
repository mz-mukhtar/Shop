<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdministrationRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\InventoryQuery;
use App\Services\OwnerReports;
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
    public function index(Request $request, TenantContext $context, PlanEligibility $plans, RetailLedger $ledger, OwnerReports $reports): Response
    {
        Gate::authorize('shop.view');
        $tenant = Tenant::query()->findOrFail($context->requireId());

        $scope = $ledger->scope($request->user());
        $actor = $request->user();
        if ($actor->role === 'cashier') {
            $session = $ledger->table('cash_sessions')->where('user_id', $actor->id)->whereNull('closed_at')->first(['id']);
            $cashAccess = $ledger->access->allows($actor, 'cash.session.open_close', $scope, true);
            $history = Gate::allows('sales.view', $scope);

            return Inertia::render('Shop/Shift', [
                'open' => (bool) $session, 'canOpen' => Gate::allows('cash.session.open_close', $scope),
                'freeTill' => ! $session && Gate::allows('cash.session.open_close', $scope)
                    && $ledger->table('cash_tills')->whereNotIn('id', $ledger->table('cash_sessions')->whereNull('closed_at')->select('till_id'))->exists(),
                'canClose' => $cashAccess && $session, 'canSell' => $history && Gate::allows('sales.create', $scope),
                'expired' => $plans->expired($tenant), 'history' => $history,
                'retained' => $session && $ledger->access->allows($actor, 'cash.entries.view', $scope, true)
                    ? (int) $ledger->table('cash_entries')->where('session_id', $session->id)->where('kind', 'sale')->sum('amount_minor') : null,
                'receipts' => $history ? $ledger->table('sales')->where('user_id', $actor->id)->whereNotNull('policy_version')->latest('id')->limit(5)->get(['id', 'reference_no', 'total_minor']) : [],
            ]);
        }
        $metrics = [];
        if (Gate::allows('reports.sales')) {
            $period = $reports->snapshot($actor, []);
            $data = $reports->data($actor, $period);
            $metrics['net_sales'] = $data['totals']['net_sales'];
            $metrics['sale_count'] = $data['records']->where('kind', 'sale')->count();
        }
        if (Gate::allows('cash.entries.view', $scope)) {
            $metrics['open_drawers'] = $ledger->table('cash_sessions')->whereNull('closed_at')->count();
        }
        if (Gate::allows('inventory.view') && Product::whereNull('archived_at')->whereNotNull('low_stock_threshold_milli')->exists()) {
            $metrics['low_stock'] = app(InventoryQuery::class)->lowStockIds()->count();
        }
        $count = $plans->productCount($tenant);
        $canManage = Gate::allows('catalog.manage');
        $atLimit = $count >= $tenant->plan_snapshot_json['max_products'];

        return Inertia::render('Shop/Home', ['shop' => $tenant->only(['name', 'status']), 'expired' => $plans->expired($tenant),
            'metrics' => $metrics,
            'setup' => $actor->role === 'owner' && ! $ledger->table('sales')->whereNotNull('policy_version')->exists(),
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
