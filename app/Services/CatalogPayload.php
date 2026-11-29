<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Exact;
use Illuminate\Database\Eloquent\Model;

class CatalogPayload
{
    /** @return array<string,mixed> */
    public function product(Product $product, bool $detail = false): array
    {
        $data = $product->only(['id', 'name', 'sku', 'barcode', 'unit', 'selling_price', 'is_published_publicly', 'lock_version']);
        $data['selling_price'] = $this->price($product);
        $data += ['archived' => $product->archived_at !== null, 'category_id' => $product->category_id, 'category_name' => $product->category?->name,
            'url' => route('shop.products.show', $product), 'edit_url' => route('shop.products.edit', $product), 'lifecycle_url' => route('shop.products.lifecycle', $product),
            'image_url' => $this->imageUrl($product)];
        if ($detail) {
            $specifications = [];
            foreach (is_array($product->parameters_json['catalog_specs_v1'] ?? null) ? $product->parameters_json['catalog_specs_v1'] : [] as $key => $value) {
                if (is_string($key) && is_string($value) && ! preg_match('/cost|profit|margin|tenant|password|token/i', $key)) {
                    $specifications[] = ['key' => mb_substr($key, 0, 40), 'value' => mb_substr($value, 0, 200)];
                }
                if (count($specifications) >= 20) {
                    break;
                }
            }
            $data += ['description' => $product->description, 'specifications' => $specifications, 'low_stock_threshold' => $product->low_stock_threshold,
                'action' => route('shop.products.update', $product), 'image_action' => route('shop.products.image.store', $product), 'image_delete_action' => route('shop.products.image.delete', $product)];
        }

        return $data;
    }

    public function imageUrl(Product $product): ?string
    {
        return $product->image_path
            ? route('shop.products.image', $product).'?v='.$product->lock_version
            : app(PublicDirectoryQuery::class)->image($product->image_url);
    }

    public function price(Product $product): string
    {
        return $product->selling_price_minor === null ? (string) $product->selling_price : Exact::format((int) $product->selling_price_minor, 2);
    }

    /** @return array<string,mixed> */
    public function directory(Model $resource, string $kind): array
    {
        $data = $resource->only($kind === 'category' ? ['id', 'name', 'slug', 'description', 'lock_version', 'products_count'] : ['id', 'name', 'contact_person', 'phone', 'email', 'address', 'notes', 'lock_version', 'inventory_batches_count']);
        $data += ['archived' => $resource->archived_at !== null, 'action' => route('shop.'.($kind === 'category' ? 'categories' : 'suppliers').'.update', $resource),
            'lifecycle_url' => route('shop.'.($kind === 'category' ? 'categories' : 'suppliers').'.lifecycle', $resource)];

        return $data;
    }
}
