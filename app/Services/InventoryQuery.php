<?php

namespace App\Services;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Support\Exact;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InventoryQuery
{
    public function __construct(private TenantContext $context) {}

    public function posted(int $productId): Builder
    {
        return InventoryBatchItem::query()->where('product_id', $productId)
            ->whereHas('batch', fn (Builder $query) => $query->where('posting_status', 'posted')->whereNotNull('available_at'));
    }

    public function eligible(int $productId, bool $lock = false): Builder
    {
        return $this->posted($productId)->where('stock_status', 'saleable')->where('qty_remaining_milli', '>', 0)
            ->orderBy(DB::table('inventory_batches')->select('available_at')->whereColumn('inventory_batches.id', 'inventory_batch_items.batch_id')->where('tenant_id', $this->context->requireId()))
            ->orderBy('batch_id')->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate());
    }

    public function lowStockIds(): \Illuminate\Database\Query\Builder
    {
        $products = Product::query()->select('id', 'low_stock_threshold_milli')->whereNull('archived_at')
            ->whereNotNull('low_stock_threshold_milli')
            ->whereDoesntHave('batchItems', fn ($q) => $q->where('stock_status', 'legacy')->where('qty_remaining', '>', 0))
            ->withSum(['batchItems as available' => fn ($q) => $q->where('stock_status', 'saleable')
                ->whereHas('batch', fn ($b) => $b->where('posting_status', 'posted')->whereNotNull('available_at'))], 'qty_remaining_milli');

        return DB::query()->fromSub($products, 'balances')->whereRaw('COALESCE(available,0) <= low_stock_threshold_milli')->select('id');
    }

    /** @return array<string,int|string|bool> */
    public function balance(Product $product, bool $costs = false): array
    {
        $query = $this->posted($product->id);
        $total = (int) (clone $query)->sum('qty_remaining_milli');
        $saleable = (int) (clone $query)->where('stock_status', 'saleable')->sum('qty_remaining_milli');
        $legacy = InventoryBatchItem::query()->where('product_id', $product->id)->where('stock_status', 'legacy')->where('qty_remaining', '>', 0)->exists();
        $result = ['quantity_milli' => $total, 'saleable_milli' => $saleable, 'quarantined_milli' => $total - $saleable, 'legacy_pending' => $legacy];
        if ($costs) {
            $value = 0;
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $result[$component.'_cost4'] = (int) (clone $query)->sum($component.'_remaining_cost4');
                $value = Exact::add($value, $result[$component.'_cost4'], Exact::COST_MAX);
            }
            $result['value_cost4'] = $value;
        }
        Exact::add(0, $total, Exact::QUANTITY_MAX);

        return $result;
    }

    /** @return array{expected_milli:int,fingerprint:string} */
    public function snapshot(Product $product): array
    {
        $balance = $this->balance($product, true);
        abort_if($balance['legacy_pending'], 409, 'inventory.legacy_pending');
        $last = DB::table('stock_movements')->where('tenant_id', $this->context->requireId())->where('product_id', $product->id)->max('id');

        return ['expected_milli' => $balance['quantity_milli'], 'fingerprint' => hash('sha256', json_encode([$product->unit, $balance, $last], JSON_THROW_ON_ERROR))];
    }

    /** Throws on a broken quantity/component invariant. */
    public function reconcile(InventoryBatchItem $item): void
    {
        $movements = DB::table('stock_movements')->where('tenant_id', $this->context->requireId())->where('batch_item_id', $item->id);
        abort_unless((int) (clone $movements)->sum('quantity_delta_milli') === (int) $item->qty_remaining_milli
            && $item->qty_remaining_milli >= 0 && $item->qty_remaining_milli <= $item->qty_received_milli, 409, 'inventory.reconciliation_failed');
        foreach (['purchase', 'transport', 'labor'] as $component) {
            $remaining = (int) $item->{$component.'_remaining_cost4'};
            abort_unless($remaining >= 0 && $remaining <= $item->{$component.'_original_cost4'}
                && (int) (clone $movements)->sum($component.'_delta_cost4') === $remaining
                && ($item->qty_remaining_milli > 0 || $remaining === 0), 409, 'inventory.reconciliation_failed');
        }
    }
}
