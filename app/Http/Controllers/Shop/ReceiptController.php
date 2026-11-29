<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiptRequest;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\InventoryService;
use App\Support\Exact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('inventory.view');
        Gate::authorize('costs.view');

        return Inertia::render('Shop/Inventory/Receipts', [
            'receipts' => InventoryReceipt::query()->with('supplier:id,name')->latest('id')->paginate(20)->through(fn (InventoryReceipt $receipt): array => [
                'id' => $receipt->id, 'supplier' => $receipt->supplier->name, 'status' => $receipt->status, 'reference' => $receipt->payload_json['reference_no'], 'url' => route('shop.receipts.show', $receipt),
            ]), 'createUrl' => Gate::allows('inventory.receive') ? route('shop.receipts.create') : null,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('inventory.receive');
        Gate::authorize('costs.view');

        return Inertia::render('Shop/Inventory/ReceiptForm', [
            'products' => Product::query()->whereNull('archived_at')->whereIn('unit', ['pcs', 'kg'])->orderBy('name')->limit(500)->get(['id', 'name', 'sku', 'unit'])->map->only(['id', 'name', 'sku', 'unit']),
            'suppliers' => Supplier::query()->whereNull('archived_at')->orderBy('name')->limit(500)->get(['id', 'name'])->map->only(['id', 'name']),
            'action' => route('shop.receipts.store'), 'operationKey' => (string) Str::uuid(), 'today' => now()->toDateString(),
        ]);
    }

    public function store(ReceiptRequest $request, InventoryService $inventory): RedirectResponse
    {
        $receipt = $inventory->draft($request->user(), $request->validated());

        return redirect()->route('shop.receipts.show', $receipt)->with('status', 'inventory.draft_saved');
    }

    public function show(InventoryReceipt $receipt, InventoryService $inventory): Response
    {
        Gate::authorize('inventory.view', $receipt);
        Gate::authorize('costs.view', $receipt);
        $calculated = $receipt->status === 'posted' ? [] : $inventory->preview($receipt);
        if ($receipt->status === 'posted') {
            $items = $receipt->batch->items()->orderBy('id')->get();
            $calculated = ['lines' => [], 'purchase_cost4' => 0, 'transport_cost4' => 0, 'labor_cost4' => 0, 'landed_cost4' => 0];
            foreach ($items as $item) {
                $line = ['product_id' => $item->product_id, 'unit' => $item->unit_snapshot, 'quantity' => Exact::quantityText((int) $item->qty_received_milli, $item->unit_snapshot),
                    'unit_purchase_cost' => Exact::format((int) $item->unit_purchase_cost4, 4), 'stock_status' => $item->stock_status, 'landed_unit_cost4' => (int) $item->landed_unit_cost4, 'landed_cost4' => 0];
                foreach (['purchase', 'transport', 'labor'] as $component) {
                    $line[$component.'_cost4'] = (int) $item->{$component.'_original_cost4'};
                    $line['landed_cost4'] = Exact::add($line['landed_cost4'], $line[$component.'_cost4'], Exact::COST_MAX);
                    $calculated[$component.'_cost4'] = Exact::add($calculated[$component.'_cost4'], $line[$component.'_cost4'], Exact::COST_MAX);
                }
                $calculated['landed_cost4'] = Exact::add($calculated['landed_cost4'], $line['landed_cost4'], Exact::COST_MAX);
                $calculated['lines'][] = $line;
            }
        }
        $names = Product::query()->whereIn('id', array_column($calculated['lines'], 'product_id'))->pluck('name', 'id');
        $lines = [];
        foreach ($calculated['lines'] as $line) {
            $lines[] = ['name' => $names[$line['product_id']] ?? '', 'unit' => $line['unit'], 'quantity' => $line['quantity'], 'unit_purchase_cost' => $line['unit_purchase_cost'],
                'purchase' => Exact::format($line['purchase_cost4'], 4), 'transport' => Exact::format($line['transport_cost4'], 4), 'labor' => Exact::format($line['labor_cost4'], 4),
                'landed' => Exact::format($line['landed_cost4'], 4), 'unit_landed' => Exact::format($line['landed_unit_cost4'], 4), 'stock_status' => $line['stock_status']];
        }

        return Inertia::render('Shop/Inventory/ReceiptShow', ['receipt' => [
            'id' => $receipt->id, 'status' => $receipt->status, 'supplier' => $receipt->supplier->name, 'reference' => $receipt->payload_json['reference_no'],
            'received_date' => $receipt->payload_json['received_date'], 'notes' => $receipt->payload_json['notes'], 'lines' => $lines,
            'purchase' => Exact::format($calculated['purchase_cost4'], 4), 'transport' => Exact::format($calculated['transport_cost4'], 4),
            'labor' => Exact::format($calculated['labor_cost4'], 4), 'landed' => Exact::format($calculated['landed_cost4'], 4),
            'lock_version' => $receipt->lock_version, 'posted_at' => $receipt->posted_at?->toIso8601String(),
        ], 'postUrl' => $receipt->status === 'draft' && Gate::allows('inventory.receive') ? route('shop.receipts.post', $receipt) : null, 'operationKey' => (string) Str::uuid()]);
    }

    public function post(Request $request, InventoryReceipt $receipt, InventoryService $inventory): RedirectResponse
    {
        Gate::authorize('inventory.receive', $receipt);
        $data = $request->validate(['tenant_id' => ['prohibited'], 'operation_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        $inventory->post($request->user(), $receipt->id, (int) $data['lock_version'], $data['operation_key']);

        return redirect()->route('shop.receipts.show', $receipt)->with('status', 'inventory.posted');
    }
}
