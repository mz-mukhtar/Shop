<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ProductMedia;
use App\Support\PlanEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductMediaController extends Controller
{
    public function show(Product $product, ProductMedia $media): StreamedResponse
    {
        Gate::authorize('view', $product);

        return $this->image($product, $media);
    }

    public function publicImage(int $id, ProductMedia $media, PlanEligibility $plans): StreamedResponse
    {
        $product = Product::query()->withoutGlobalScope('tenant')->whereKey($id)->whereNull('archived_at')->where('is_published_publicly', true)->whereHas('tenant', fn ($query) => $query->where('status', 'active')->where('is_public_in_directory', true))->with('tenant')->firstOrFail();
        abort_unless($plans->feature($product->tenant, 'live_showcase'), 404);

        return $this->image($product, $media);
    }

    public function store(Request $request, Product $product, ProductMedia $media): RedirectResponse
    {
        Gate::authorize('update', $product);
        $data = $request->validate(['image' => ['required', 'file', 'max:2048'], 'lock_version' => ['required', 'integer', 'min:1']], ['image.*' => 'catalogui.image_help']);
        $media->replace($request->user(), $product, $request->file('image'), (int) $data['lock_version']);

        return redirect()->route('shop.products.show', $product)->with('status', 'catalogui.saved');
    }

    public function destroy(Request $request, Product $product, ProductMedia $media): RedirectResponse
    {
        Gate::authorize('update', $product);
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);
        $media->remove($request->user(), $product, (int) $data['lock_version']);

        return redirect()->route('shop.products.show', $product)->with('status', 'catalogui.saved');
    }

    private function image(Product $product, ProductMedia $media): StreamedResponse
    {
        abort_unless($media->ownedPath($product->image_path, (int) $product->tenant_id) && Storage::disk('local')->exists($product->image_path), 404);

        return Storage::disk('local')->response($product->image_path, 'product.png', ['Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'"], 'inline');
    }
}
