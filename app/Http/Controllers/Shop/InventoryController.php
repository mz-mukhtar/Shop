<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryQuery;
use App\Support\Exact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventory.view');
        $filters = $request->validate(['low' => 'nullable|boolean', 'search' => ['nullable', 'string', 'max:100']]);
        $query = Product::query()->when($filters['search'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $search) => $search->whereLike('name', '%'.$term.'%')->orWhereLike('sku', '%'.$term.'%')));
        if ($request->boolean('low')) {
            $query->whereIn('id', app(InventoryQuery::class)->lowStockIds());
        }
        $posted = fn (Builder $q) => $q->whereHas('batch', fn (Builder $batch) => $batch->where('posting_status', 'posted')->whereNotNull('available_at'));
        $query->withSum(['batchItems as on_hand_milli' => $posted], 'qty_remaining_milli')
            ->withSum(['batchItems as available_milli' => fn (Builder $q) => $posted($q)->where('stock_status', 'saleable')], 'qty_remaining_milli')
            ->withExists(['batchItems as legacy_pending' => fn (Builder $q) => $q->where('stock_status', 'legacy')->where('qty_remaining', '>', 0)]);
        $costs = Gate::allows('costs.view');
        if ($costs) {
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $query->withSum(['batchItems as '.$component.'_value' => $posted], $component.'_remaining_cost4');
            }
        }
        $products = $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()->through(function (Product $product) use ($costs): array {
            $threshold = $product->low_stock_threshold_milli;
            $row = ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'unit' => $product->unit,
                'on_hand' => Exact::quantityText((int) $product->on_hand_milli, $product->unit), 'available' => Exact::quantityText((int) $product->available_milli, $product->unit),
                'legacy_pending' => (bool) $product->legacy_pending, 'low_stock' => ! $product->legacy_pending && $threshold !== null && $product->available_milli <= $threshold,
                'url' => route('shop.inventory.show', $product)];
            if ($costs) {
                $row['value'] = Exact::format(Exact::add(Exact::add((int) $product->purchase_value, (int) $product->transport_value, Exact::COST_MAX), (int) $product->labor_value, Exact::COST_MAX), 4);
            }

            return $row;
        });

        return Inertia::render('Shop/Inventory/Index', ['products' => $products, 'filters' => $filters, 'indexUrl' => route('shop.inventory.index'), 'links' => $this->links(), 'costs' => $costs]);
    }

    public function show(Product $product, InventoryQuery $stock): Response
    {
        Gate::authorize('inventory.view', $product);
        $costs = Gate::allows('costs.view', $product);
        $balance = $stock->balance($product, $costs);
        $batches = InventoryBatchItem::query()->where('product_id', $product->id)->with('batch')->orderByDesc('id')->paginate(20)->through(function (InventoryBatchItem $item) use ($costs): array {
            $row = ['id' => $item->id, 'batch_code' => $item->batch->batch_code, 'status' => $item->stock_status,
                'remaining' => $item->stock_status === 'legacy' ? null : Exact::quantityText((int) $item->qty_remaining_milli, $item->unit_snapshot), 'available_at' => $item->batch->available_at?->toIso8601String()];
            if ($costs && $item->stock_status !== 'legacy') {
                foreach (['purchase', 'transport', 'labor'] as $component) {
                    $row[$component] = Exact::format((int) $item->{$component.'_remaining_cost4'}, 4);
                }
            }

            return $row;
        });

        return Inertia::render('Shop/Inventory/StockShow', ['product' => ['name' => $product->name, 'sku' => $product->sku, 'unit' => $product->unit],
            'balance' => ['on_hand' => Exact::quantityText($balance['quantity_milli'], $product->unit), 'available' => Exact::quantityText($balance['saleable_milli'], $product->unit), 'quarantined' => Exact::quantityText($balance['quarantined_milli'], $product->unit), 'legacy_pending' => $balance['legacy_pending']],
            'batches' => $batches, 'costs' => $costs, 'links' => $this->links(), 'movementUrl' => route('shop.movements.index', ['product' => $product->id])]);
    }

    public function movements(Request $request): Response
    {
        Gate::authorize('inventory.view');
        $filter = $request->validate(['product' => ['nullable', 'integer', 'min:1']]);
        if (isset($filter['product'])) {
            Product::query()->findOrFail($filter['product']);
        }
        $costs = Gate::allows('costs.view');
        $rows = StockMovement::query()->when($filter['product'] ?? null, fn (Builder $query, int $id) => $query->where('product_id', $id))->latest('id')->paginate(30)->withQueryString();
        $products = Product::query()->whereIn('id', $rows->pluck('product_id'))->get(['id', 'name', 'unit'])->keyBy('id');
        $rows->through(function (StockMovement $movement) use ($costs, $products): array {
            $product = $products[$movement->product_id];
            $row = ['id' => $movement->id, 'product' => $product->name, 'unit' => $product->unit, 'quantity' => Exact::quantityText($movement->quantity_delta_milli, $product->unit), 'reason' => $movement->reason, 'posted_at' => $movement->posted_at->toIso8601String()];
            if ($costs) {
                foreach (['purchase', 'transport', 'labor'] as $component) {
                    $row[$component] = Exact::format($movement->{$component.'_delta_cost4'}, 4);
                }
            }

            return $row;
        });

        return Inertia::render('Shop/Inventory/Movements', ['movements' => $rows, 'costs' => $costs, 'links' => $this->links()]);
    }

    private function links(): array
    {
        return ['stock' => route('shop.inventory.index'), 'receipts' => Gate::allows('costs.view') ? route('shop.receipts.index') : null,
            'receive' => Gate::allows('inventory.receive') && Gate::allows('costs.view') ? route('shop.receipts.create') : null,
            'movements' => route('shop.movements.index'), 'counts' => Gate::allows('inventory.adjust.propose') || Gate::allows('inventory.adjust.approve') ? route('shop.counts.index') : null];
    }
}
