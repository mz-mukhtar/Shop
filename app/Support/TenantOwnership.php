<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleBatchAllocation;
use App\Models\SaleLine;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TenantOwnership
{
    public function __construct(private TenantContext $context) {}

    public function assertOwned(Model $model): void
    {
        $tenantId = $this->context->requireId();
        if ($model->tenant_id !== null && ! is_int($model->tenant_id) && ! (is_string($model->tenant_id) && ctype_digit($model->tenant_id))) {
            throw ValidationException::withMessages(['tenant_id' => 'Select the authorized shop.']);
        }

        if (($model->tenant_id !== null && (int) $model->tenant_id !== $tenantId)
            || ($model->exists && (int) $model->getRawOriginal('tenant_id') !== $tenantId)) {
            throw ValidationException::withMessages(['tenant_id' => 'The record does not belong to the authorized shop.']);
        }
    }

    public function validate(Model $model): void
    {
        $this->assertOwned($model);
        $model->tenant_id = $this->context->requireId();
        $relations = match (true) {
            $model instanceof InventoryReceipt => ['supplier_id' => [Supplier::class, false], 'actor_id' => [User::class, false], 'batch_id' => [InventoryBatch::class, true]],
            $model instanceof StockMovement => ['product_id' => [Product::class, false], 'batch_item_id' => [InventoryBatchItem::class, false], 'actor_id' => [User::class, false]],
            $model instanceof StockCount => ['actor_id' => [User::class, false], 'reviewer_id' => [User::class, true]],
            $model instanceof StockCountLine => ['stock_count_id' => [StockCount::class, false], 'product_id' => [Product::class, false]],
            $model instanceof Product => ['category_id' => [Category::class, true]],
            $model instanceof InventoryBatch => ['supplier_id' => [Supplier::class, true]],
            $model instanceof InventoryBatchItem => ['batch_id' => [InventoryBatch::class, false], 'product_id' => [Product::class, false]],
            $model instanceof Sale => ['customer_id' => [Customer::class, true], 'user_id' => [User::class, true]],
            $model instanceof SaleLine => ['sale_id' => [Sale::class, false], 'product_id' => [Product::class, true]],
            $model instanceof SaleBatchAllocation => ['sale_line_id' => [SaleLine::class, false], 'inventory_batch_item_id' => [InventoryBatchItem::class, false]],
            default => [],
        };
        $parents = [];
        foreach ($relations as $field => [$parentClass, $nullable]) {
            $id = $model->getAttribute($field);
            if ($id === null && $nullable) {
                continue;
            }
            if ($id !== null && ! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
                throw ValidationException::withMessages([$field => 'Select a related record from the authorized shop.']);
            }
            $parent = $id === null ? null : $parentClass::query()->where('tenant_id', $this->context->requireId())->find($id);
            if ($parent === null) {
                throw ValidationException::withMessages([$field => 'Select a related record from the authorized shop.']);
            }
            $parents[$field] = $parent;
        }
        if ($model instanceof SaleBatchAllocation
            && ($parents['sale_line_id']->is_custom_item
                || (int) $parents['sale_line_id']->product_id !== (int) $parents['inventory_batch_item_id']->product_id)) {
            throw ValidationException::withMessages(['inventory_batch_item_id' => 'The batch must match the sale line product.']);
        }
    }
}
