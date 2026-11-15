<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Services\StockCountService;
use App\Support\Exact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockCountController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('inventory.adjust.propose');

        return Inertia::render('Shop/Inventory/Counts', ['counts' => StockCount::query()->latest('id')->paginate(20)->through(fn (StockCount $count) => ['id' => $count->id, 'status' => $count->status, 'url' => route('shop.counts.show', $count)]),
            'products' => Product::query()->whereNull('archived_at')->whereIn('unit', ['pcs', 'kg'])->orderBy('name')->limit(500)->get(['id', 'name', 'unit'])->map->only(['id', 'name', 'unit']), 'action' => route('shop.counts.store')]);
    }

    public function store(Request $request, StockCountService $counts): RedirectResponse
    {
        Gate::authorize('inventory.adjust.propose');
        $count = $counts->create($request->user(), $request->only(['products', 'notes', 'tenant_id']));

        return redirect()->route('shop.counts.show', $count)->with('status', 'inventory.draft_saved');
    }

    public function show(StockCount $count): Response
    {
        Gate::authorize('inventory.adjust.propose', $count);
        $count->load('lines.product:id,name');

        return Inertia::render('Shop/Inventory/CountShow', ['count' => ['id' => $count->id, 'status' => $count->status, 'notes' => $count->notes, 'lock_version' => $count->lock_version,
            'lines' => $count->lines->map(fn (StockCountLine $line): array => ['id' => $line->id, 'name' => $line->product->name, 'unit' => $line->unit_snapshot, 'expected' => Exact::quantityText($line->expected_milli, $line->unit_snapshot), 'actual' => $line->actual_milli === null ? '' : Exact::quantityText($line->actual_milli, $line->unit_snapshot)])->all()],
            'submitUrl' => $count->status === 'draft' ? route('shop.counts.submit', $count) : null,
            'reviewUrl' => $count->status === 'submitted' && Gate::allows('inventory.adjust.approve', $count) ? route('shop.counts.review', $count) : null]);
    }

    public function submit(Request $request, StockCount $count, StockCountService $counts): RedirectResponse
    {
        Gate::authorize('inventory.adjust.propose', $count);
        $counts->submit($request->user(), $count->id, $request->only(['lock_version', 'lines', 'tenant_id']));

        return redirect()->route('shop.counts.show', $count)->with('status', 'inventory.count_saved');
    }

    public function review(Request $request, StockCount $count, StockCountService $counts): RedirectResponse
    {
        Gate::authorize('inventory.adjust.approve', $count);
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'tenant_id' => ['prohibited']]);
        $counts->review($request->user(), $count->id, (int) $data['lock_version']);

        return redirect()->route('shop.counts.show', $count)->with('status', 'inventory.count_saved');
    }
}
