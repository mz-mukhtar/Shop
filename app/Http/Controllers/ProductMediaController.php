<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ProductMedia;
use App\Services\PublicDirectoryQuery;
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

    public function publicImage(int $id, ProductMedia $media, PublicDirectoryQuery $directory): StreamedResponse
    {
        $product = $directory->visibleProduct($id)->firstOrFail();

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
