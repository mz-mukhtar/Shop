<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiptRequest;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\InventoryService;
use App\Support\Exact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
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

    public function lookup(Request $request, string $kind): JsonResponse
    {
        Gate::authorize('inventory.receive');
        Gate::authorize('costs.view');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $products = $kind === 'products';
        $query = $products ? Product::query()->whereIn('unit', ['pcs', 'kg']) : Supplier::query();
        $term = '%'.($data['q'] ?? '').'%';
        $results = $query->whereNull('archived_at')->where(function (Builder $search) use ($term, $products): void {
            $search->whereLike('name', $term);
            if ($products) {
                $search->orWhereLike('sku', $term)->orWhereLike('barcode', $term);
            }
        })->orderBy('name')->orderBy('id')->simplePaginate(20, $products ? ['id', 'name', 'sku', 'unit'] : ['id', 'name']);

        return response()->json(['items' => $results->items(), 'more' => $results->hasMorePages()]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(InventoryReceipt $receipt): Response
    {
        return $this->form($receipt);
    }

    private function form(?InventoryReceipt $receipt): Response
    {
        Gate::authorize('inventory.receive');
        Gate::authorize('costs.view');
        abort_if($receipt && $receipt->status !== 'draft', 409, 'inventory.conflict');
        $products = $receipt ? Product::query()->whereIn('id', array_column($receipt->payload_json['lines'], 'product_id'))->get(['id', 'name', 'sku', 'unit', 'archived_at']) : [];

        return Inertia::render('Shop/Inventory/ReceiptForm', [
            'products' => $products, 'supplier' => $receipt?->supplier?->only('id', 'name', 'archived_at'),
            'draft' => $receipt?->payload_json, 'version' => $receipt?->lock_version,
            'productSearch' => route('shop.receipts.lookup', 'products'), 'supplierSearch' => route('shop.receipts.lookup', 'suppliers'),
            'action' => $receipt ? route('shop.receipts.update', $receipt) : route('shop.receipts.store'),
            'operationKey' => (string) Str::uuid(), 'today' => now('Africa/Addis_Ababa')->toDateString(),
        ]);
    }

    public function update(ReceiptRequest $request, InventoryReceipt $receipt, InventoryService $inventory): RedirectResponse
    {
        $inventory->draft($request->user(), $request->validated(), $receipt->id, $request->integer('lock_version'));

        return redirect()->route('shop.receipts.show', $receipt)->with('status', 'inventory.draft_saved');
    }

    public function cancel(Request $request, InventoryReceipt $receipt, InventoryService $inventory): RedirectResponse
    {
        Gate::authorize('inventory.receive', $receipt);
        Gate::authorize('costs.view', $receipt);
        $data = $request->validate(['operation_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        $inventory->cancel($request->user(), $receipt->id, (int) $data['lock_version'], $data['operation_key']);

        return redirect()->route('shop.receipts.show', $receipt)->with('status', 'inventory.cancelled');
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
        $products = Product::query()->whereIn('id', array_column($calculated['lines'], 'product_id'))->get(['id', 'name', 'unit', 'archived_at'])->keyBy('id');
        $invalidSelection = (bool) $receipt->supplier->archived_at;
        $lines = [];
        foreach ($calculated['lines'] as $line) {
            $product = $products->get($line['product_id']);
            $invalidSelection = $invalidSelection || ! $product || $product->archived_at || $product->unit !== $line['unit'];
            $lines[] = ['name' => $product?->name ?? '', 'unit' => $line['unit'], 'quantity' => $line['quantity'], 'unit_purchase_cost' => $line['unit_purchase_cost'],
                'purchase' => Exact::format($line['purchase_cost4'], 4), 'transport' => Exact::format($line['transport_cost4'], 4), 'labor' => Exact::format($line['labor_cost4'], 4),
                'landed' => Exact::format($line['landed_cost4'], 4), 'unit_landed' => Exact::format($line['landed_unit_cost4'], 4), 'stock_status' => $line['stock_status']];
        }

        return Inertia::render('Shop/Inventory/ReceiptShow', ['receipt' => [
            'id' => $receipt->id, 'status' => $receipt->status, 'supplier' => $receipt->supplier->name, 'reference' => $receipt->payload_json['reference_no'],
            'received_date' => $receipt->payload_json['received_date'], 'notes' => $receipt->payload_json['notes'], 'lines' => $lines,
            'purchase' => Exact::format($calculated['purchase_cost4'], 4), 'transport' => Exact::format($calculated['transport_cost4'], 4),
            'labor' => Exact::format($calculated['labor_cost4'], 4), 'landed' => Exact::format($calculated['landed_cost4'], 4),
            'lock_version' => $receipt->lock_version, 'posted_at' => $receipt->posted_at?->toIso8601String(),
        ], 'editUrl' => $receipt->status === 'draft' && Gate::allows('inventory.receive') ? route('shop.receipts.edit', $receipt) : null,
            'cancelUrl' => $receipt->status === 'draft' && Gate::allows('inventory.receive') ? route('shop.receipts.cancel', $receipt) : null,
            'invalidSelection' => $invalidSelection && $receipt->status === 'draft', 'stockUrl' => route('shop.inventory.index'), 'postUrl' => ! $invalidSelection && $receipt->status === 'draft' && Gate::allows('inventory.receive') ? route('shop.receipts.post', $receipt) : null, 'operationKey' => (string) Str::uuid()]);
    }

    public function post(Request $request, InventoryReceipt $receipt, InventoryService $inventory): RedirectResponse
    {
        Gate::authorize('inventory.receive', $receipt);
        $data = $request->validate(['tenant_id' => ['prohibited'], 'operation_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        $inventory->post($request->user(), $receipt->id, (int) $data['lock_version'], $data['operation_key']);

        return redirect()->route('shop.receipts.show', $receipt)->with('status', 'inventory.posted');
    }
}
