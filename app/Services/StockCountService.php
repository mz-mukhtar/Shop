<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Support\Exact;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

class StockCountService
{
    public function __construct(private InventoryService $inventory, private InventoryQuery $stock) {}

    /** @param array<string,mixed> $input */
    public function create(User $actor, array $input): StockCount
    {
        $data = Validator::make($input, ['tenant_id' => ['prohibited'], 'products' => ['required', 'array', 'list', 'min:1', 'max:100'], 'products.*' => ['required', 'integer', 'min:1', 'distinct'], 'notes' => ['nullable', 'string', 'max:2000']])->validate();

        return $this->inventory->coordinated($actor, 'inventory.adjust.propose', function () use ($actor, $data): StockCount {
            $products = Product::query()->whereIn('id', $data['products'])->whereNull('archived_at')->orderBy('id')->lockForUpdate()->get();
            if ($products->count() !== count($data['products'])) {
                throw ValidationException::withMessages(['products' => 'inventory.invalid_product']);
            }
            $count = new StockCount;
            $count->forceFill(['actor_id' => $actor->id, 'status' => 'draft', 'lock_version' => 1, 'notes' => $data['notes'] ?? null])->save();
            foreach ($products as $product) {
                abort_unless(in_array($product->unit, ['pcs', 'kg'], true), 409, 'inventory.invalid_unit');
                $snapshot = $this->stock->snapshot($product);
                $line = new StockCountLine;
                $line->forceFill(['stock_count_id' => $count->id, 'product_id' => $product->id, 'unit_snapshot' => $product->unit, 'expected_milli' => $snapshot['expected_milli'], 'stock_fingerprint' => $snapshot['fingerprint']])->save();
            }

            return $count;
        });
    }

    /** @param array<string,mixed> $input */
    public function submit(User $actor, int $countId, array $input): StockCount
    {
        $data = Validator::make($input, ['tenant_id' => ['prohibited'], 'lock_version' => ['required', 'integer', 'min:1'], 'lines' => ['required', 'array', 'list', 'min:1', 'max:100'], 'lines.*' => ['array:id,actual'], 'lines.*.id' => ['required', 'integer', 'min:1', 'distinct'], 'lines.*.actual' => ['required', 'string', 'max:20']])->validate();

        return $this->inventory->coordinated($actor, 'inventory.adjust.propose', function () use ($countId, $data): StockCount {
            $count = $this->locked($countId);
            abort_unless($count->status === 'draft' && $count->lock_version === (int) $data['lock_version'], 409, 'inventory.conflict');
            $lines = $count->lines()->orderBy('product_id')->lockForUpdate()->get()->keyBy('id');
            if ($lines->count() !== count($data['lines']) || array_diff(array_column($data['lines'], 'id'), $lines->keys()->all())) {
                throw ValidationException::withMessages(['lines' => 'inventory.invalid_count']);
            }
            $stale = false;
            foreach ($data['lines'] as $submitted) {
                $line = $lines[$submitted['id']];
                try {
                    $actual = Exact::quantity($submitted['actual'], $line->unit_snapshot, true);
                } catch (InvalidArgumentException|OverflowException $exception) {
                    throw ValidationException::withMessages(['lines' => $exception->getMessage()]);
                }
                $stale = $this->isStale($line) || $stale;
                $line->forceFill(['actual_milli' => $actual])->save();
            }
            $count->forceFill(['status' => $stale ? 'stale' : 'submitted', 'submitted_at' => now(), 'lock_version' => $count->lock_version + 1])->save();

            return $count;
        });
    }

    public function review(User $actor, int $countId, int $version): StockCount
    {
        return $this->inventory->coordinated($actor, 'inventory.adjust.approve', function () use ($actor, $countId, $version): StockCount {
            $count = $this->locked($countId);
            abort_unless($count->status === 'submitted' && $count->lock_version === $version, 409, 'inventory.conflict');
            $stale = false;
            foreach ($count->lines()->orderBy('product_id')->lockForUpdate()->get() as $line) {
                $stale = $this->isStale($line) || $stale;
            }
            $count->forceFill(['status' => $stale ? 'stale' : 'reviewed', 'reviewer_id' => $actor->id, 'reviewed_at' => now(), 'lock_version' => $version + 1])->save();

            return $count;
        });
    }

    private function locked(int $id): StockCount
    {
        $count = StockCount::query()->findOrFail($id);
        $ids = $count->lines()->pluck('product_id');
        Product::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        return StockCount::query()->lockForUpdate()->findOrFail($id);
    }

    private function isStale(StockCountLine $line): bool
    {
        $product = Product::query()->findOrFail($line->product_id);

        return $product->archived_at !== null || $product->unit !== $line->unit_snapshot
            || ! hash_equals($line->stock_fingerprint, $this->stock->snapshot($product)['fingerprint']);
    }
}
