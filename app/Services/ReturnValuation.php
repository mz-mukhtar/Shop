<?php

namespace App\Services;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Support\Exact;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReturnValuation
{
    public const POLICY = 'p05-2026-11-29-returns';

    public function __construct(private RetailLedger $ledger, private InventoryQuery $inventory) {}

    public function quote(int $saleId, array $data): array
    {
        $sale = $this->ledger->table('sales')->where('policy_version', Exact::POLICY)->where('currency', 'ETB')->find($saleId) ?? abort(404);
        $payment = $this->ledger->table('cash_payments')->where('sale_id', $saleId)->firstOrFail();
        $lines = $this->ledger->table('sale_lines')->where('sale_id', $saleId)->get()->keyBy('id');
        $allocated = $used = $slices = [];
        $refund = $tax = $cogs = $restored = 0;
        $rows = $data['items'];
        foreach (collect($rows)->groupBy('line') as $parts) {
            if ($parts->pluck('disposition')->unique()->count() > 1) {
                abort_if($parts->contains(fn (array $part): bool => empty($part['allocation'])), 422, 'retail.mixed_lots');
            }
        }
        usort($rows, fn ($a, $b) => [$a['line'], empty($a['allocation']), $a['allocation'] ?? 0, $a['disposition']] <=> [$b['line'], empty($b['allocation']), $b['allocation'] ?? 0, $b['disposition']]);
        foreach ($rows as $row) {
            $line = $lines->get($row['line']) ?? abort(422, 'retail.return_limit');
            abort_unless($line->policy_version === Exact::POLICY && $line->qty_milli > 0 && $line->net_minor + $line->line_tax_minor === $line->line_total_minor, 409, 'retail.return_limit');
            $remaining = Exact::quantity($row['quantity'], $line->unit_snapshot);
            abort_unless($remaining > 0, 422, 'retail.return_limit');
            $prior = $this->ledger->table('return_allocations');
            $used[$line->id] ??= (int) (clone $prior)->where('sale_line_id', $line->id)->sum('quantity_milli');
            abort_if($line->qty_milli < $used[$line->id] + $remaining, 409, 'retail.return_limit');
            $candidates = $this->ledger->table('sale_batch_allocations')->where('sale_line_id', $line->id)->where('policy_version', Exact::POLICY)
                ->when(! empty($row['allocation']), fn ($q) => $q->where('id', $row['allocation']))->orderByDesc('sequence')->orderByDesc('id')->get();
            foreach ($candidates as $a) {
                $allocated[$a->id] ??= (int) (clone $prior)->where('allocation_id', $a->id)->sum('quantity_milli');
                $before = $allocated[$a->id];
                $take = min($remaining, $a->qty_allocated_milli - $before);
                if ($take <= 0) {
                    continue;
                }
                $original = $this->inventory->posted($line->product_id)->find($a->inventory_batch_item_id) ?? abort(409, 'retail.return_limit');
                $resell = $row['disposition'] === 'resellable';
                $destination = $row['destination'] ?? 'original';
                if ($resell) {
                    $product = Product::findOrFail($line->product_id);
                    abort_unless(! $product->archived_at && $product->unit === $line->unit_snapshot && $original->unit_snapshot === $line->unit_snapshot
                        && $original->stock_status === 'saleable' && ! $this->inventory->balance($product)['legacy_pending'], 409, 'retail.inspection_required');
                    $this->inventory->reconcile($original);
                }
                $start = $used[$line->id];
                $end = $start + $take;
                $gross0 = Exact::rounded($line->line_total_minor, $start, $line->qty_milli);
                $gross1 = Exact::rounded($line->line_total_minor, $end, $line->qty_milli);
                $lineTax = fn (int $gross): int => $line->line_total_minor ? Exact::rounded($line->line_tax_minor, $gross, $line->line_total_minor) : 0;
                $slice = ['allocation_id' => (int) $a->id, 'sale_line_id' => (int) $line->id, 'source' => (int) $original->id, 'product' => (int) $line->product_id, 'unit' => $line->unit_snapshot,
                    'destination' => $resell ? $destination : null, 'quantity_milli' => $take, 'disposition' => $row['disposition'], 'attribution' => empty($row['allocation']) ? 'reverse_original' : 'identified',
                    'gross_minor' => $gross1 - $gross0, 'tax_minor' => $lineTax($gross1) - $lineTax($gross0), 'previous_milli' => $before];
                foreach (['purchase_cost4', 'transport_cost4', 'labor_cost4', 'posted_cogs_minor'] as $field) {
                    abort_if($a->$field === null, 409, 'retail.return_limit');
                    $slice[$field] = Exact::rounded($a->$field, $before + $take, $a->qty_allocated_milli) - Exact::rounded($a->$field, $before, $a->qty_allocated_milli);
                }
                $refund += $slice['gross_minor'];
                $tax += $slice['tax_minor'];
                if ($resell) {
                    $cogs += $slice['posted_cogs_minor'];
                    $restored += $slice['purchase_cost4'] + $slice['transport_cost4'] + $slice['labor_cost4'];
                }
                $slices[] = $slice;
                $used[$line->id] = $end;
                $allocated[$a->id] += $take;
                $remaining -= $take;
                if ($remaining === 0) {
                    break;
                }
            }
            abort_if($remaining, 409, 'retail.return_limit');
        }
        $priorRefund = (int) $this->ledger->table('customer_returns')->where('sale_id', $sale->id)->where('status', 'posted')->sum('refund_minor');
        abort_if($priorRefund + $refund > $payment->retained_minor, 409, 'retail.return_limit');

        return compact('slices', 'refund', 'tax', 'cogs') + ['bridge' => $cogs * 100 - $restored];
    }

    public function settle(int $returnId, int $actor, int $operation, array $proposal): void
    {
        $tenant = $this->ledger->context->requireId();
        $now = now('UTC');
        $movements = [];
        foreach ($proposal['slices'] as $slice) {
            $destination = null;
            if ($slice['disposition'] === 'resellable') {
                $destination = $slice['source'];
                if ($slice['destination'] === 'linked') {
                    $batch = DB::table('inventory_batches')->insertGetId(['tenant_id' => $tenant, 'batch_code' => 'R-'.Str::ulid(), 'received_date' => $now->copy()->timezone('Africa/Addis_Ababa')->toDateString(), 'posting_status' => 'posted', 'source_kind' => 'inspected_return', 'currency' => 'ETB', 'policy_version' => self::POLICY, 'available_at' => $now, 'actor_id' => $actor]);
                    $values = ['tenant_id' => $tenant, 'batch_id' => $batch, 'product_id' => $slice['product'], 'stock_status' => 'saleable', 'unit_snapshot' => $slice['unit'], 'qty_received_milli' => $slice['quantity_milli'], 'qty_remaining_milli' => 0];
                    foreach (['purchase', 'transport', 'labor'] as $component) {
                        $values[$component.'_original_cost4'] = $slice[$component.'_cost4'];
                        $values[$component.'_remaining_cost4'] = 0;
                    }
                    $destination = DB::table('inventory_batch_items')->insertGetId($values);
                }
                $movement = $movements[$destination] ?? ['quantity_delta_milli' => 0, 'purchase_delta_cost4' => 0, 'transport_delta_cost4' => 0, 'labor_delta_cost4' => 0];
                $movement['quantity_delta_milli'] += $slice['quantity_milli'];
                foreach (['purchase', 'transport', 'labor'] as $component) {
                    $movement[$component.'_delta_cost4'] += $slice[$component.'_cost4'];
                }
                $movements[$destination] = $movement;
            }
            DB::table('return_allocations')->insert(Arr::except($slice, ['source', 'product', 'unit', 'destination', 'previous_milli']) + ['destination_id' => $destination, 'return_id' => $returnId, 'tenant_id' => $tenant]);
        }
        ksort($movements);
        foreach ($movements as $id => $movement) {
            $item = InventoryBatchItem::query()->lockForUpdate()->findOrFail($id);
            $values = ['qty_remaining_milli' => $item->qty_remaining_milli + $movement['quantity_delta_milli']];
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $field = $component.'_remaining_cost4';
                $values[$field] = $item->$field + $movement[$component.'_delta_cost4'];
            }
            $this->ledger->table('inventory_batch_items')->where('id', $id)->update($values);
            DB::table('stock_movements')->insert($movement + ['tenant_id' => $tenant, 'batch_item_id' => $id, 'product_id' => $item->product_id, 'operation_id' => $operation, 'actor_id' => $actor, 'reason' => 'customer_return', 'policy_version' => self::POLICY, 'posted_at' => $now]);
            $this->inventory->reconcile($item->refresh());
        }
    }
}
