<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\CustomerReturns;
use App\Services\OwnerReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReturnsController extends Controller
{
    public function settings(Request $request, CustomerReturns $service): Response
    {
        abort_unless($service->ledger->access->allows($request->user(), 'shop.settings.update'), 403);

        return Inertia::render('Shop/Returns/Settings', ['selected' => $service->settings(), 'staff' => $service->ledger->table('users')->where('is_active', true)->whereNotNull('email_verified_at')->whereIn('role', ['manager', 'storekeeper'])->orderBy('name')->get(['id', 'name', 'role'])]);
    }

    public function save(Request $request, CustomerReturns $service): JsonResponse
    {
        return response()->json($service->manage($request->user(), $request->input('operation_key', ''), $request->all()));
    }

    public function index(Request $request, CustomerReturns $service, OwnerReports $reports): Response
    {
        $user = $request->user();
        $mode = $service->settings()['mode'];
        $current = $service->eligible($user, $mode);
        $one = $service->eligible($user, 'one');
        abort_unless($current || $one, 403);
        $lookup = $request->validate(['reference' => 'nullable|string|max:80'])['reference'] ?? null;
        $ledger = $service->ledger;
        $sale = null;
        if ($lookup && $current) {
            $found = $ledger->table('sales')->where('reference_no', $lookup)->whereNotNull('policy_version')->first(['id']);
            if ($found) {
                $sale = $service->sale($found->id, $user);
            }
        }
        $record = null;
        if ($request->filled('return')) {
            $record = $service->record((int) $request->input('return'));
            abort_unless($service->eligible($user, $record->mode), 403);
            $sale = $service->sale($record->sale_id, $user);
        }
        $period = $reports->detail($request, 'refund', (int) $request->query('return'));
        if ($period) {
            return Inertia::render('Shop/Records/Refund', [
                'reportUrl' => route('shop.reports.index', $reports->parameters($period)),
                'reference' => $sale->reference_no, 'refund' => $record->refund_minor, 'tax' => $record->tax_minor, 'posted' => $record->posted_at,
            ]);
        }
        $list = $ledger->table('customer_returns')->when($user->role === 'storekeeper', fn ($q) => $q->where('mode', 'one'))->latest('id')->simplePaginate(20, ['id', 'sale_id', 'status', 'mode', 'refund_minor']);
        $lines = $sale ? $ledger->table('sale_lines')->where('sale_id', $sale->id)->orderBy('id')->get(['id', 'description', 'unit_snapshot', 'qty_milli'])->map(function ($l) use ($ledger) {
            $l->remaining_milli = $l->qty_milli - (int) $ledger->table('return_allocations')->where('sale_line_id', $l->id)->sum('quantity_milli');
            $l->allocations = $ledger->table('sale_batch_allocations')->where('sale_line_id', $l->id)->orderBy('sequence')->get(['id', 'sequence', 'inventory_batch_item_id']);

            return $l;
        }) : [];

        $drawers = DB::table('cash_sessions')->where('cash_sessions.tenant_id', $user->tenant_id)
            ->join('cash_tills', 'cash_tills.id', '=', 'cash_sessions.till_id')->whereColumn('cash_sessions.tenant_id', 'cash_tills.tenant_id');
        $requestData = $record ? json_decode($record->request_data, true) : null;
        $actors = $record ? $ledger->table('users')->whereIn('id', [$record->requester_id, $record->approver_id])->pluck('name', 'id') : collect();
        $funding = isset($requestData['session']) ? (clone $drawers)->where('cash_sessions.id', $requestData['session'])->first(['cash_tills.name', 'cash_sessions.closed_at']) : null;

        return Inertia::render('Shop/Returns/Index', ['history' => $list, 'reference' => $lookup, 'mode' => $record?->mode ?? $mode,
            'sale' => $sale ? ['id' => $sale->id, 'reference' => $sale->reference_no, 'lines' => $lines] : null,
            'record' => $record ? ['id' => $record->id, 'status' => $record->status, 'version' => $record->version, 'data' => $requestData, 'funding' => $funding, 'refund' => $record->refund_minor, 'tax' => $record->tax_minor,
                'requester' => $actors->get($record->requester_id), 'approver' => $actors->get($record->approver_id),
                'edit' => $user->id === (int) $record->requester_id && $record->status !== 'posted',
                'approve' => $record->status === 'requested' && $service->eligible($user, $record->mode, true) && ($record->mode === 'one' || $user->id !== (int) $record->requester_id),
                'post' => $record->status === 'approved' && $service->eligible($user, $record->mode, true) && $user->id === (int) $record->approver_id] : null,
            'drawers' => $sale ? $drawers->whereNull('closed_at')->select(['cash_sessions.id', 'cash_tills.name'])->get() : []]);
    }

    public function act(Request $request, string $action, int $id, CustomerReturns $service): JsonResponse
    {
        return response()->json($service->act($request->user(), $action, $id, $request->all()));
    }
}
