<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CatalogCsv;
use App\Support\Exact;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogImportController extends Controller
{
    public function index(Request $request, CatalogCsv $csv): Response
    {
        Gate::authorize('catalog.import');
        $id = $request->validate(['preview' => ['nullable', 'integer', 'min:1']])['preview'] ?? null;
        $preview = $id ? $csv->find($request->user(), $id) : null;

        return Inertia::render('Shop/CatalogImport', ['preview' => $preview ? ['id' => $preview->id, 'status' => $preview->status, 'expires_at' => $preview->expires_at,
            'rows' => json_decode($preview->rows_json, true), 'errors' => json_decode($preview->errors_json, true)] : null,
            'routes' => ['upload' => route('shop.imports.preview'), 'commit' => $id ? route('shop.imports.commit', $id) : null, 'template' => route('shop.imports.template'), 'export' => route('shop.imports.export')]]);
    }

    public function preview(Request $request, CatalogCsv $csv): RedirectResponse
    {
        Gate::authorize('catalog.import');
        $request->validate(['file' => ['required', 'file', 'max:2048']]);
        $id = $csv->preview($request->user(), $request->file('file'));

        return redirect()->route('shop.imports.index', ['preview' => $id]);
    }

    public function commit(Request $request, int $preview, CatalogCsv $csv): RedirectResponse
    {
        Gate::authorize('catalog.import');
        $request->validate(['confirm' => ['required', 'accepted']]);
        $csv->commit($request->user(), $preview);

        return redirect()->route('shop.imports.index', ['preview' => $preview])->with('status', 'catalogui.imported');
    }

    public function download(Request $request, CatalogCsv $csv): StreamedResponse
    {
        $template = $request->routeIs('shop.imports.template');
        if ($template) {
            Gate::authorize('catalog.import');
        } else {
            abort_unless($csv->canExport($request->user()), 403);
        }

        $tenantId = app(TenantContext::class)->requireId();

        return response()->streamDownload(function () use ($template, $tenantId): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, CatalogCsv::HEADERS, ',', '"', '');
            if (! $template) {
                foreach (Product::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->with(['category' => fn ($query) => $query->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->select(['id', 'slug'])])->orderBy('id')->lazyById(200) as $product) {
                    fputcsv($stream, array_map(CatalogCsv::safeCell(...), [$product->sku, $product->barcode, $product->category?->slug, $product->name, $product->description, $product->unit, $product->selling_price_minor === null ? $product->selling_price : Exact::format((int) $product->selling_price_minor, 2)]), ',', '"', '');
                }
            }
            fclose($stream);
        }, $template ? 'catalog-template.csv' : 'catalog-metadata.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
