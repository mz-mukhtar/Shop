<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Services\CashCheckout;
use App\Services\CustomerReturns;
use App\Services\OwnerReports;
use App\Services\RetailLedger;
use App\Support\Exact;
use App\Support\PlanEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function index(Request $request, RetailLedger $ledger, PlanEligibility $plans): Response
    {
        $actor = $request->user();
        $scope = $ledger->scope($actor);
        $can = fn (string $cap, bool $reconcile = false): bool => $ledger->access->allows($actor, $cap, $scope, $reconcile);
        $history = $can('sales.view');
        $cash = $can('cash.entries.view', true);
        abort_unless($history || $cash || $can('cash.session.open_close', true), 403);
        $expired = $plans->expired($actor->tenant);
        $sessions = $ledger->table('cash_sessions')->when($actor->role === 'cashier', fn ($q) => $q->where('user_id', $actor->id));
        $own = (clone $sessions)->whereNull('closed_at')->where('user_id', $actor->id)->first();
        $canSell = $can('sales.create') && $history;
        $drawers = $cash ? (clone $sessions)->select(['id', 'till_id', 'user_id', 'closed_at', 'expected_minor', 'counted_minor', 'variance_minor', 'reviewed_at'])
            ->selectSub($ledger->table('cash_tills')->select('name')->whereColumn('id', 'cash_sessions.till_id'), 'till_name')
            ->latest('id')->simplePaginate(15, ['*'], 'sessions')->through(fn ($s) => [...(array) $s, 'balance' => Exact::format($s->closed_at ? $s->expected_minor : $ledger->expected($s->id), 2)]) : null;

        return Inertia::render('Shop/Sales/Index', [
            'session' => $own?->id, 'scopeKey' => $actor->tenant_id.'-'.$actor->id, 'expired' => $expired, 'canSell' => $canSell,
            'canInventory' => $plans->feature($actor->tenant, 'inventory_batches'), 'canOverride' => $can('sales.override'), 'canBelow' => $can('sales.below_cost'),
            'canCustomers' => $can('customers.view'), 'canOpen' => $can('cash.session.open_close'), 'canClose' => $can('cash.session.open_close', true), 'canManage' => $can('cash.tills.manage'),
            'canMove' => $can('cash.move'), 'canReview' => $can('cash.review', true), 'drawers' => $drawers,
            'tills' => $can('cash.session.open_close') ? $ledger->table('cash_tills')->whereNotIn('id', $ledger->table('cash_sessions')->whereNull('closed_at')->select('till_id'))->orderBy('name')->get(['id', 'name']) : [],
            'sales' => $history ? Sale::query()->when($actor->role === 'cashier', fn ($q) => $q->where('user_id', $actor->id))->whereNotNull('policy_version')->latest('id')->simplePaginate(20, ['id', 'reference_no', 'sold_at', 'total_minor'])->withQueryString() : null,
        ]);
    }

    public function lookup(Request $request, RetailLedger $ledger): JsonResponse
    {
        abort_unless($ledger->access->allows($request->user(), 'sales.create'), 403);
        $data = $request->validate(['q' => 'nullable|string|max:120', 'page' => 'nullable|integer|between:1,10000']);
        $pattern = '%'.strtr($data['q'] ?? '', ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $items = Product::query()->whereNull('archived_at')->whereNotNull('selling_price_minor')->whereIn('unit', ['pcs', 'kg'])->when($request->boolean('exact'), fn ($q) => $q->where(fn ($match) => $match->where('barcode', $data['q'] ?? '')->orWhere('sku', $data['q'] ?? '')))->where(fn ($q) => $q->whereRaw("name like ? escape '!' OR sku like ? escape '!' OR barcode like ? escape '!'", [$pattern, $pattern, $pattern]))->orderBy('name')->orderBy('id')->simplePaginate(20, ['id', 'name', 'sku', 'barcode', 'unit', 'selling_price_minor']);

        return response()->json(['items' => $items->items(), 'more' => $items->hasMorePages()]);
    }

    public function quote(Request $request, CashCheckout $checkout): JsonResponse
    {
        return response()->json($checkout->quote($request->user(), $request->all()));
    }

    public function post(Request $request, CashCheckout $checkout): JsonResponse
    {
        $result = $checkout->post($request->user(), $request->all());

        return response()->json($result + ['receipt' => route('shop.sales.receipt', $result['id'])]);
    }

    public function drawer(Request $request, string $action, RetailLedger $ledger): JsonResponse
    {
        $ledger->restoreSubmission($request);
        $fields = match ($action) {
            'till.create' => ['name' => 'required|string|max:80'],
            'cash.open' => ['till' => 'required|integer|min:1', 'amount' => 'required|string|max:22'],
            'cash.close' => ['session' => 'required|integer|min:1', 'amount' => 'required|string|max:22'],
            'cash.review' => ['session' => 'required|integer|min:1'],
            default => ['session' => 'required|integer|min:1', 'amount' => 'required|string|max:22', 'reason' => 'required|string|max:180'],
        };

        $data = $request->validate(['operation_key' => 'required|uuid', ...$fields]);
        if ($request->boolean('prepare') && in_array($action, ['cash.in', 'cash.out'], true)) {
            $session = $ledger->table('cash_sessions')->find($data['session']) ?? abort(404);
            abort_unless($ledger->access->allows($request->user(), 'cash.move', $ledger->scope($request->user(), $session->user_id)), 403);

            return response()->json(['ticket' => $ledger->ticket($request, $data)]);
        }

        return response()->json($ledger->drawer($request->user(), $action, $data));
    }

    public function entries(Request $request, int $id, RetailLedger $ledger, OwnerReports $reports): Response
    {
        $actor = $request->user();
        $session = $ledger->table('cash_sessions')->find($id) ?? abort(404);
        abort_unless($ledger->access->allows($actor, 'cash.entries.view', $ledger->scope($actor, $session->user_id), true), 403);
        $period = $reports->detail($request, 'close', $id);
        $entries = $ledger->table('cash_entries')->when($period, fn ($q) => $q->where('operation_id', '<=', $period['last']))->where('session_id', $id)
            ->select(['id', 'kind', 'posted_at', 'reason', 'amount_minor'])
            ->selectSub($ledger->table('users')->whereColumn('users.id', 'cash_entries.actor_id')->select('name'), 'actor')
            ->orderByDesc('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Shop/Sales/Drawer', [
            'reportUrl' => $period ? route('shop.reports.index', $reports->parameters($period)) : null,
            'till' => $ledger->table('cash_tills')->where('id', $session->till_id)->value('name'),
            'expected' => $session->expected_minor ?? $ledger->expected($id), 'counted' => $session->counted_minor,
            'variance' => $session->variance_minor, 'entries' => $entries,
        ]);
    }

    public function receipt(Request $request, int $id, RetailLedger $ledger, OwnerReports $reports): Response
    {
        $sale = Sale::query()->whereNotNull('policy_version')->findOrFail($id);
        abort_unless($ledger->access->allows($request->user(), 'sales.view', $sale), 403);

        $period = $reports->detail($request, 'sale', $id);

        return Inertia::render('Shop/Sales/Receipt', ['reportUrl' => $period ? route('shop.reports.index', $reports->parameters($period)) : null, 'canReturn' => app(CustomerReturns::class)->eligible($request->user(), app(CustomerReturns::class)->settings()['mode']), 'sale' => $sale->only(['id', 'sold_at', 'reference_no', 'subtotal_minor', 'tax_amount_minor', 'total_minor', 'currency']),
            'lines' => $ledger->table('sale_lines')->where('sale_id', $id)->orderBy('id')->get(['description', 'unit_snapshot', 'qty_milli', 'unit_price_minor', 'line_total_minor', 'line_tax_minor']),
            'payment' => $ledger->table('cash_payments')->where('sale_id', $id)->firstOrFail(['tender_minor', 'change_minor', 'retained_minor'])]);
    }
}
