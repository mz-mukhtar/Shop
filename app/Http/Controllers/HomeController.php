<?php

namespace App\Http\Controllers;

use App\Models\InventoryBatch;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Public live-inventory showcase — no cart, no delivery.
     */
    public function index(): Response
    {
        $plans = SubscriptionPlan::query()->orderBy('sort_order')->get();

        $shops = Tenant::query()
            ->with(['products.batchItems', 'plan'])
            ->where('status', 'active')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'description' => $tenant->description,
                'category' => $tenant->category,
                'phone' => $tenant->phone,
                'email' => $tenant->email,
                'address' => $tenant->address,
                'working_hours' => $tenant->working_hours,
                'plan' => $tenant->plan?->only(['name', 'slug']),
                'tax_mode' => $tenant->tax_mode,
                'tax_label' => $tenant->taxLabel(),
                'total_stock' => (int) $tenant->inventoryBatchItems()->sum('qty_remaining'),
                'products' => $tenant->products->map(fn ($product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'selling_price' => (float) $product->selling_price,
                    'unit' => $product->unit,
                    'parameters' => $product->parameters_json ?? [],
                    'image_url' => $product->image_url,
                    'live_stock_quantity' => $product->live_stock_quantity,
                    'is_low_stock' => $product->is_low_stock,
                    'stock_status' => $this->stockStatus($product->live_stock_quantity, $product->is_low_stock),
                ])->values(),
            ])->values();

        return Inertia::render('Welcome', [
            'plans' => $plans,
            'shops' => $shops,
            'stats' => [
                'tenants' => Tenant::query()->count(),
                'products' => $plans ? \App\Models\Product::query()->count() : 0,
                'batches' => InventoryBatch::query()->count(),
                'total_units' => \App\Models\InventoryBatchItem::query()->sum('qty_remaining'),
            ],
            'csrfToken' => csrf_token(),
        ]);
    }

    /**
     * Human-readable stock status for the showcase badge.
     */
    private function stockStatus(int $quantity, bool $isLowStock): string
    {
        if ($quantity <= 0) {
            return 'out_of_stock';
        }

        return $isLowStock ? 'low_stock' : 'in_stock';
    }

    /**
     * Store any authenticated OTP audit / dev-log flag if needed.
     */
    public function ping(Request $request): JsonResponse
    {
        return response()->json(['pong' => true]);
    }
}
