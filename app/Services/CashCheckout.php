<?php

namespace App\Services;

use App\Models\InventoryBatchItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Exact;
use App\Support\FifoAllocation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

class CashCheckout
{
    public function __construct(private RetailLedger $ledger, private InventoryQuery $stock, private FifoAllocation $fifo) {}

    public function cart(array $input): array
    {
        $data = Validator::make($input, ['customer_id' => 'nullable|integer|min:1', 'session' => 'required|integer|min:1', 'lines' => 'required|array|list|min:1|max:100',
            'lines.*' => 'array:product_id,quantity,unit,override,reason,below_cost', 'lines.*.product_id' => 'required|integer|min:1|distinct',
            'lines.*.unit' => 'required|in:pcs,kg', 'lines.*.quantity' => 'required|string|max:24', 'lines.*.override' => 'nullable|string|max:22',
            'lines.*.reason' => 'nullable|string|max:180', 'lines.*.below_cost' => 'sometimes|boolean'])->validate();
        $lines = [];
        try {
            foreach ($data['lines'] as $line) {
                $lines[] = ['id' => (int) $line['product_id'], 'unit' => $line['unit'], 'qty' => Exact::quantity($line['quantity'], $line['unit']),
                    'override' => isset($line['override']) ? $this->ledger->money($line['override']) : null, 'reason' => trim($line['reason'] ?? ''), 'below' => (bool) ($line['below_cost'] ?? false)];
            }
        } catch (InvalidArgumentException|OverflowException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }
        usort($lines, fn ($a, $b) => $a['id'] <=> $b['id']);

        return ['customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null, 'session' => (int) $data['session'], 'lines' => $lines];
    }

    private function calculate(User $actor, Tenant $tenant, array $cart, bool $lock): array
    {
        abort_unless($this->ledger->access->allows($actor, 'sales.create'), 403);
        if ($cart['customer_id'] !== null) {
            abort_unless($this->ledger->access->allows($actor, 'customers.view'), 403);
            $this->ledger->table('customers')->where('id', $cart['customer_id'])->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        }
        $products = Product::query()->whereIn('id', array_column($cart['lines'], 'id'))->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $rate = match ($tenant->tax_mode) {
            'none' => 0,'vat_15' => 150000,'tot_2' => 20000,'tot_10' => 100000,'custom' => $tenant->tax_rate_percent4 ?? abort(409, 'retail.invalid_tax'),
            default => abort(409, 'retail.invalid_tax'),
        };
        $mode = $tenant->tax_mode === 'none' ? 'off' : ($tenant->tax_inclusive ? 'included' : 'added');
        $lines = [];
        $net = $tax = $total = $cogs = $discount = 0;
        foreach ($cart['lines'] as $row) {
            $product = $products->get($row['id']);
            abort_unless($product && ! $product->archived_at && $product->unit === $row['unit'] && $product->selling_price_minor !== null, 422, 'inventory.invalid_product');
            abort_if($this->stock->balance($product)['legacy_pending'], 409, 'inventory.legacy_pending');
            $normal = (int) $product->selling_price_minor;
            $price = $row['override'] ?? $normal;
            if ($price !== $normal) {
                abort_unless($this->ledger->access->allows($actor, 'sales.override', $product), 403);
                abort_if($row['reason'] === '', 422, 'retail.reason');
            }
            $charge = Exact::tax($price, $row['qty'], $rate, $mode);
            $lots = $this->stock->eligible($product->id, $lock)->get()->keyBy('id');
            $allocations = $this->fifo->plan($lots->values()->toArray(), $row['qty']);
            $weights = [];
            $cost = 0;
            foreach ($allocations as $allocation) {
                $lot = $lots[$allocation['batch_item_id']];
                abort_unless($lot->unit_snapshot === $product->unit, 409, 'inventory.reconciliation_failed');
                $this->stock->reconcile($lot);
                $weight = $allocation['purchase_cost4'] + $allocation['labor_cost4'] + $allocation['transport_cost4'];
                $weights[] = $weight;
                $cost = Exact::add($cost, $weight, Exact::COST_MAX);
            }
            if ($cost > $charge['net'] * 100) {
                abort_unless($row['below'] && $this->ledger->access->allows($actor, 'sales.below_cost', $product) && $row['reason'] !== '', 422, 'retail.price_review');
            }
            $posting = Exact::postedCost($cost);
            $shares = Exact::allocate($posting['cogs_minor'], $weights);
            foreach ($allocations as $i => &$allocation) {
                $allocation['posted_cogs_minor'] = $shares[$i];
            } unset($allocation);
            $lineDiscount = Exact::rounded(max(0, $normal - $price), $row['qty'], 1000, Exact::MONEY_MAX);
            $lines[] = ['discount_minor' => $lineDiscount, 'product_id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'unit' => $product->unit, 'qty' => $row['qty'], 'price' => $price, 'normal' => $normal,
                'reason' => $row['reason'], 'below' => $row['below'], 'cost' => $cost, 'allocations' => $allocations, ...$charge, ...$posting];
            $net = Exact::add($net, $charge['net'], Exact::MONEY_MAX);
            $tax = Exact::add($tax, $charge['tax'], Exact::MONEY_MAX);
            $total = Exact::add($total, $charge['total'], Exact::MONEY_MAX);
            $cogs = Exact::add($cogs, $posting['cogs_minor'], Exact::MONEY_MAX);
            $discount = Exact::add($discount, $lineDiscount, Exact::MONEY_MAX);
        }
        $session = $this->ledger->table('cash_sessions')->when($lock, fn ($q) => $q->lockForUpdate())->find($cart['session']) ?? abort(404);
        abort_unless((int) $session->user_id === (int) $actor->id, 403);
        abort_if($session->closed_at, 409, 'retail.state');

        return compact('lines', 'net', 'tax', 'total', 'cogs', 'discount', 'rate', 'mode') + ['customer_id' => $cart['customer_id'], 'tax_label' => $tenant->tax_mode, 'session' => $session->id];
    }

    private function signature(User $actor, array $quote): string
    {
        return hash_hmac('sha256', json_encode([$actor->tenant_id, $actor->id, Exact::POLICY, $quote], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function quote(User $actor, array $input): array
    {
        $cart = $this->cart($input);
        try {
            $quote = $this->calculate($actor, Tenant::findOrFail($this->ledger->context->requireId()), $cart, false);
        } catch (InvalidArgumentException|OverflowException $e) {
            throw ValidationException::withMessages(['lines' => $e->getMessage()]);
        }

        return ['token' => $this->signature($actor, $quote), 'net' => Exact::format($quote['net'], 2), 'tax' => Exact::format($quote['tax'], 2), 'total' => Exact::format($quote['total'], 2),
            'lines' => array_map(fn ($line) => ['name' => $line['name'], 'quantity' => Exact::quantityText($line['qty'], $line['unit']), 'unit' => $line['unit'], 'price' => Exact::format($line['price'], 2), 'total' => Exact::format($line['total'], 2)], $quote['lines'])];
    }

    public function post(User $actor, array $input): array
    {
        $data = Validator::make($input, ['token' => 'required|string|size:64', 'operation_key' => 'required|uuid', 'tender' => 'required|string|max:22'])->validate();
        $cart = $this->cart($input);
        $tender = $this->ledger->money($data['tender']);

        return $this->ledger->run($actor, 'sale.post', $data['operation_key'], [$cart, $tender, $data['token']], function (User $user, Tenant $tenant, bool $replay): void {
            abort_unless($this->ledger->access->allows($user, $replay ? 'sales.view' : 'sales.create', $this->ledger->scope($user)), 403);
            abort_unless($this->ledger->access->allows($user, 'sales.view', $this->ledger->scope($user)), 403);
        }, function (User $user, Tenant $tenant, int $operation) use ($cart, $data, $tender): int {
            $quote = $this->calculate($user, $tenant, $cart, true);
            abort_unless(hash_equals($this->signature($user, $quote), $data['token']), 409, 'retail.reprice');
            abort_if($tender < $quote['total'], 422, 'retail.tender_short');
            $common = ['tenant_id' => $tenant->id, 'policy_version' => Exact::POLICY];
            $sale = DB::table('sales')->insertGetId($common + ['customer_id' => $cart['customer_id'], 'customer_type' => $cart['customer_id'] ? 'registered' : 'walk_in', 'user_id' => $user->id, 'session_id' => $cart['session'], 'currency' => 'ETB', 'sold_at' => now('UTC'), 'reference_no' => 'S-'.Str::ulid(),
                'tax_mode' => $quote['tax_label'], 'tax_rate_percent4' => $quote['rate'], 'tax_inclusive' => $quote['mode'] === 'included', 'subtotal_minor' => $quote['net'],
                'tax_amount_minor' => $quote['tax'], 'discount_amount_minor' => $quote['discount'], 'total_minor' => $quote['total'], 'total_cogs_minor' => $quote['cogs'], 'gross_profit_minor' => $quote['net'] - $quote['cogs']]);
            foreach ($quote['lines'] as $line) {
                $id = DB::table('sale_lines')->insertGetId($common + ['sale_id' => $sale, 'product_id' => $line['product_id'], 'description' => $line['name'], 'sku_snapshot' => $line['sku'],
                    'unit_snapshot' => $line['unit'], 'qty_milli' => $line['qty'], 'normal_price_minor' => $line['normal'], 'unit_price_minor' => $line['price'], 'adjustment_reason' => $line['reason'],
                    'tax_rate_percent4' => $quote['rate'], 'tax_treatment' => $quote['mode'], 'line_tax_minor' => $line['tax'], 'net_minor' => $line['net'], 'line_total_minor' => $line['total'],
                    'discount_minor' => $line['discount_minor'], 'line_cogs_minor' => $line['cogs_minor'], 'line_profit_minor' => $line['net'] - $line['cogs_minor'], 'allocated_cost4' => $line['cost'], 'rounding_bridge_cost4' => $line['bridge_cost4']]);
                foreach ($line['allocations'] as $index => $allocation) {
                    $item = InventoryBatchItem::query()->where('product_id', $line['product_id'])->findOrFail($allocation['batch_item_id']);
                    DB::table('sale_batch_allocations')->insert($common + ['sale_line_id' => $id, 'inventory_batch_item_id' => $item->id, 'unit_snapshot' => $line['unit'],
                        'qty_allocated_milli' => $allocation['quantity_milli'], 'sequence' => $index + 1, ...Arr::only($allocation, ['posted_cogs_minor', 'purchase_cost4', 'labor_cost4', 'transport_cost4'])]);
                    $balances = ['qty_remaining_milli' => $item->qty_remaining_milli - $allocation['quantity_milli']];
                    $movement = ['quantity_delta_milli' => -$allocation['quantity_milli']];
                    foreach (['purchase', 'transport', 'labor'] as $component) {
                        $balances[$component.'_remaining_cost4'] = $item->{$component.'_remaining_cost4'} - $allocation[$component.'_cost4'];
                        $movement[$component.'_delta_cost4'] = -$allocation[$component.'_cost4'];
                    }
                    $this->ledger->table('inventory_batch_items')->where('id', $item->id)->update($balances);
                    DB::table('stock_movements')->insert($common + $movement + ['product_id' => $line['product_id'], 'batch_item_id' => $item->id, 'operation_id' => $operation, 'actor_id' => $user->id, 'reason' => 'cash_sale', 'posted_at' => now('UTC')]);
                    $this->stock->reconcile($item->refresh());
                }
            }
            $entry = $this->ledger->entry($user, $cart['session'], $operation, 'sale', $quote['total']);
            DB::table('cash_payments')->insert(['tenant_id' => $tenant->id, 'sale_id' => $sale, 'cash_entry_id' => $entry, 'tender_minor' => $tender, 'change_minor' => $tender - $quote['total'], 'retained_minor' => $quote['total']]);

            return $sale;
        });
    }
}
