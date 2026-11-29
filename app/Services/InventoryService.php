<?php

namespace App\Services;

use App\Http\Requests\ReceiptRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryBatchItem;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\Exact;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

class InventoryService
{
    public function __construct(private TenantContext $context, private Capabilities $access, private ReceiptCalculator $calculator, private InventoryQuery $stock) {}

    /** @template T @param Closure(Tenant):T $callback @return T */
    public function coordinated(User $actor, string $capability, Closure $callback): mixed
    {
        return $this->transaction(function () use ($actor, $capability, $callback): mixed {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->context->requireId());
            abort_unless($this->access->allows($actor, $capability), 403);

            return $callback($tenant);
        });
    }

    /** @template T @param Closure():T $callback @return T */
    private function transaction(Closure $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (QueryException $exception) {
                if ($attempt >= 3 || ! in_array((int) ($exception->errorInfo[1] ?? 0), [1205, 1213], true)) {
                    throw $exception;
                }
                usleep($attempt * 10000);
            }
        }
    }

    /** @param array<string,mixed> $input */
    public function draft(User $actor, array $input, ?int $receiptId = null, ?int $version = null): InventoryReceipt
    {
        $data = Validator::make($input, ReceiptRequest::receiptRules())->validate();
        $key = $data['operation_key'];
        unset($data['operation_key']);
        $payload = $this->normalize($data);

        $kind = $receiptId === null ? 'receipt.draft' : 'receipt.edit';

        return $this->operation($actor, $key, $kind, $receiptId === null ? $payload : [$receiptId, $version, $payload], function () use ($actor, $payload, $receiptId, $version): InventoryReceipt {
            $receipt = $receiptId === null ? new InventoryReceipt : $this->lockedDraft($receiptId, $version);
            $this->validateReferences($payload);
            $receipt->forceFill(['supplier_id' => $payload['supplier_id'], 'actor_id' => $receipt->actor_id ?? $actor->id,
                'payload_json' => $payload, 'status' => 'draft', 'lock_version' => ($receipt->lock_version ?? 0) + 1])->save();

            return $receipt;
        });
    }

    /** @return array<string,mixed> */
    public function preview(InventoryReceipt $receipt): array
    {
        return $this->calculate($receipt->payload_json);
    }

    private function lockedDraft(int $receiptId, int $version): InventoryReceipt
    {
        $receipt = InventoryReceipt::query()->lockForUpdate()->findOrFail($receiptId);
        abort_unless($receipt->status === 'draft' && $receipt->lock_version === $version, 409, 'inventory.conflict');

        return $receipt;
    }

    public function cancel(User $actor, int $receiptId, int $version, string $key): InventoryReceipt
    {
        return $this->operation($actor, $key, 'receipt.cancel', [$receiptId, $version], function () use ($receiptId, $version): InventoryReceipt {
            $receipt = $this->lockedDraft($receiptId, $version);
            $receipt->forceFill(['status' => 'cancelled', 'lock_version' => $version + 1])->save();

            return $receipt;
        });
    }

    public function post(User $actor, int $receiptId, int $version, string $key): InventoryReceipt
    {
        return $this->operation($actor, $key, 'receipt.post', ['receipt_id' => $receiptId, 'version' => $version], function (int $operationId) use ($actor, $receiptId, $version): InventoryReceipt {
            $receipt = $this->lockedDraft($receiptId, $version);
            $payload = $receipt->payload_json;
            $products = $this->validateReferences($payload);
            $calculated = $this->calculate($payload);
            $postedAt = now('UTC');
            $batch = new InventoryBatch;
            $batch->forceFill(['batch_code' => 'RCPT-'.$receipt->id, 'supplier_id' => $receipt->supplier_id,
                'received_date' => $payload['received_date'], 'reference_no' => $payload['reference_no'], 'notes' => $payload['notes'],
                'transport_total' => null, 'labor_total' => null,
                'transport_total_minor' => intdiv($calculated['transport_cost4'], 100), 'labor_total_minor' => intdiv($calculated['labor_cost4'], 100),
                'posting_status' => 'posted', 'currency' => 'ETB', 'source_kind' => 'supplier_receipt', 'policy_version' => Exact::POLICY, 'available_at' => $postedAt, 'actor_id' => $actor->id])->save();
            foreach ($calculated['lines'] as $line) {
                $balance = $this->stock->balance($products[$line['product_id']], true);
                abort_if($balance['legacy_pending'], 409, 'inventory.legacy_pending');
                Exact::add($balance['quantity_milli'], $line['quantity_milli'], Exact::QUANTITY_MAX);
                Exact::add($balance['value_cost4'], $line['landed_cost4'], Exact::COST_MAX);
                $item = new InventoryBatchItem;
                $values = ['batch_id' => $batch->id, 'product_id' => $line['product_id'], 'unit_snapshot' => $line['unit'], 'stock_status' => $line['stock_status'],
                    'qty_received' => null, 'qty_remaining' => null, 'qty_received_milli' => $line['quantity_milli'], 'qty_remaining_milli' => $line['quantity_milli'],
                    'unit_purchase_cost' => null, 'unit_transport_cost' => null, 'unit_labor_cost' => null, 'landed_unit_cost' => null,
                    'unit_purchase_cost4' => $line['unit_purchase_cost4'], 'landed_unit_cost4' => $line['landed_unit_cost4']];
                foreach (['purchase', 'transport', 'labor'] as $component) {
                    $values[$component.'_original_cost4'] = $values[$component.'_remaining_cost4'] = $line[$component.'_cost4'];
                }
                $item->forceFill($values)->save();
                $movement = new StockMovement;
                $movement->forceFill(['product_id' => $item->product_id, 'batch_item_id' => $item->id, 'operation_id' => $operationId, 'actor_id' => $actor->id,
                    'reason' => 'supplier_receipt', 'quantity_delta_milli' => $line['quantity_milli'], 'purchase_delta_cost4' => $line['purchase_cost4'],
                    'transport_delta_cost4' => $line['transport_cost4'], 'labor_delta_cost4' => $line['labor_cost4'], 'posted_at' => $postedAt, 'policy_version' => Exact::POLICY])->save();
                $this->stock->reconcile($item);
            }
            $receipt->forceFill(['status' => 'posted', 'batch_id' => $batch->id, 'posted_at' => $postedAt, 'lock_version' => $version + 1])->save();

            return $receipt;
        });
    }

    /** @param array<string,mixed> $payload @param Closure(int):InventoryReceipt $callback */
    private function operation(User $actor, string $key, string $kind, array $payload, Closure $callback): InventoryReceipt
    {
        Validator::make(['operation_key' => $key], ['operation_key' => ['required', 'uuid']])->validate();
        $key = strtolower($key);
        $tenantId = $this->context->requireId();
        $hash = hash('sha256', json_encode([$tenantId, $actor->id, $kind, $payload], JSON_THROW_ON_ERROR));

        return $this->transaction(function () use ($actor, $key, $kind, $hash, $callback, $tenantId): InventoryReceipt {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $operation = DB::table('tenant_operations')->where('tenant_id', $tenantId)->where('operation_key', $key)->lockForUpdate()->first();
            abort_unless($this->access->allows($actor, 'inventory.receive') && $this->access->allows($actor, 'costs.view'), 403);
            if ($operation) {
                abort_unless((int) $operation->actor_id === (int) $actor->id && $operation->kind === $kind && hash_equals($operation->payload_hash, $hash), 409, 'inventory.key_conflict');
                abort_unless($operation->result_id !== null, 409, 'inventory.conflict');

                return InventoryReceipt::query()->findOrFail($operation->result_id);
            }
            $id = DB::table('tenant_operations')->insertGetId(['tenant_id' => $tenantId, 'operation_key' => $key, 'actor_id' => $actor->id, 'kind' => $kind, 'payload_hash' => $hash, 'created_at' => now('UTC')]);
            try {
                $receipt = $callback($id);
            } catch (InvalidArgumentException|OverflowException $exception) {
                throw ValidationException::withMessages(['receipt' => $exception->getMessage()]);
            }
            DB::table('tenant_operations')->where('tenant_id', $tenantId)->where('id', $id)->update(['result_id' => $receipt->id]);

            return $receipt;
        });
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function normalize(array $data): array
    {
        $calculated = $this->calculate($data);
        $lines = [];
        foreach ($calculated['lines'] as $line) {
            $lines[] = ['product_id' => (int) $line['product_id'], 'unit' => $line['unit'], 'quantity' => Exact::quantityText($line['quantity_milli'], $line['unit']),
                'unit_purchase_cost' => Exact::format($line['unit_purchase_cost4'], 4), 'zero_cost_acknowledged' => (bool) ($line['zero_cost_acknowledged'] ?? false), 'stock_status' => $line['stock_status']];
        }

        return ['supplier_id' => (int) $data['supplier_id'], 'received_date' => $data['received_date'], 'reference_no' => $data['reference_no'] ?? null, 'notes' => $data['notes'] ?? null,
            'transport_total' => Exact::format(intdiv($calculated['transport_cost4'], 100), 2), 'labor_total' => Exact::format(intdiv($calculated['labor_cost4'], 100), 2), 'lines' => $lines];
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    private function calculate(array $payload): array
    {
        try {
            return $this->calculator->calculate($payload['lines'], $payload['transport_total'], $payload['labor_total']);
        } catch (InvalidArgumentException|OverflowException $exception) {
            throw ValidationException::withMessages(['receipt' => $exception->getMessage()]);
        }
    }

    /** @param array<string,mixed> $payload @return \Illuminate\Support\Collection<int,Product> */
    private function validateReferences(array $payload): Collection
    {
        if (! Supplier::query()->whereNull('archived_at')->whereKey($payload['supplier_id'])->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'inventory.invalid_supplier']);
        }
        $products = Product::query()->whereIn('id', array_column($payload['lines'], 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($payload['lines'] as $line) {
            $product = $products->get($line['product_id']);
            if (! $product || $product->archived_at !== null || $product->unit !== $line['unit']) {
                throw ValidationException::withMessages(['lines' => 'inventory.invalid_product']);
            }
        }

        return $products;
    }
}
