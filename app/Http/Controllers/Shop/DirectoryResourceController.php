<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogRequest;
use App\Models\Category;
use App\Models\Supplier;
use App\Services\CatalogPayload;
use App\Services\CatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DirectoryResourceController extends Controller
{
    public function index(Request $request, CatalogPayload $payload): Response
    {
        $supplier = $request->routeIs('shop.suppliers.*');
        Gate::authorize($supplier ? 'suppliers.view' : 'catalog.view');
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'archived' => ['nullable', 'boolean']]);
        $query = $supplier ? Supplier::query()->withCount('inventoryBatches') : Category::query()->withCount('products');
        $records = $query->when($filters['search'] ?? null, fn (Builder $q, string $term) => $q->whereLike('name', '%'.$term.'%'))
            ->when($filters['archived'] ?? false, fn (Builder $q) => $q->whereNotNull('archived_at'), fn (Builder $q) => $q->whereNull('archived_at'))->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        $kind = $supplier ? 'supplier' : 'category';

        return Inertia::render('Shop/CatalogResources', ['kind' => $kind, 'records' => $records->through(fn (Model $record) => $payload->directory($record, $kind)), 'filters' => $filters,
            'canManage' => Gate::allows($supplier ? 'suppliers.manage' : 'catalog.manage'), 'action' => route('shop.'.($supplier ? 'suppliers' : 'categories').'.store'), 'indexUrl' => route('shop.'.($supplier ? 'suppliers' : 'categories').'.index')]);
    }

    public function store(CatalogRequest $request, CatalogService $catalog): RedirectResponse
    {
        $kind = $request->routeIs('shop.suppliers.*') ? 'supplier' : 'category';
        $catalog->directory($request->user(), $kind, $request->validated());

        return redirect()->route('shop.'.($kind === 'supplier' ? 'suppliers' : 'categories').'.index')->with('status', 'catalogui.saved');
    }

    public function update(CatalogRequest $request, CatalogService $catalog): RedirectResponse
    {
        $record = $request->route('category') ?? $request->route('supplier');
        Gate::authorize('update', $record);
        $catalog->directory($request->user(), $record instanceof Category ? 'category' : 'supplier', $request->validated(), $record);

        return back()->with('status', 'catalogui.saved');
    }

    public function lifecycle(CatalogRequest $request, CatalogService $catalog): RedirectResponse
    {
        $record = $request->route('category') ?? $request->route('supplier');
        Gate::authorize('update', $record);
        $catalog->lifecycle($request->user(), $record, $request->validated());

        return back()->with('status', 'catalogui.saved');
    }
}
