<?php

namespace App\Services;

use App\Support\Exact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use OverflowException;

/** Version 1 additive conversion. Never reconstructs cost pools or FIFO provenance. */
class LegacyNumericConversion
{
    /** @return array<string,array<string,array{string,int,int,bool}>> */
    public static function columns(): array
    {
        $money = fn (string $name, bool $signed = false): array => [$name.'_minor', 2, Exact::MONEY_MAX, $signed];
        $cost = fn (string $name): array => [$name.'4', 4, Exact::COST_MAX, false];
        $quantity = fn (string $name): array => [$name.'_milli', 3, Exact::QUANTITY_MAX, false];

        return [
            'products' => ['low_stock_threshold' => $quantity('low_stock_threshold'), 'selling_price' => $money('selling_price')],
            'inventory_batches' => ['transport_total' => $money('transport_total'), 'labor_total' => $money('labor_total'), 'target_markup_percent' => ['target_markup_percent4', 4, 1_000_000, false]],
            'inventory_batch_items' => ['qty_received' => $quantity('qty_received'), 'qty_remaining' => $quantity('qty_remaining'),
                'unit_purchase_cost' => $cost('unit_purchase_cost'), 'unit_transport_cost' => $cost('unit_transport_cost'), 'unit_labor_cost' => $cost('unit_labor_cost'), 'landed_unit_cost' => $cost('landed_unit_cost'), 'suggested_selling_price' => $money('suggested_selling_price')],
            'sale_lines' => ['qty' => $quantity('qty'), 'unit_price' => $money('unit_price'), 'unit_cost' => $cost('unit_cost'), 'line_total' => $money('line_total'), 'line_tax' => $money('line_tax'), 'line_cogs' => $money('line_cogs'), 'line_profit' => $money('line_profit', true)],
            'sale_batch_allocations' => ['qty_allocated' => $quantity('qty_allocated'), 'unit_landed_cost' => $cost('unit_landed_cost'), 'unit_purchase_cost' => $cost('unit_purchase_cost'), 'unit_transport_cost' => $cost('unit_transport_cost'), 'unit_labor_cost' => $cost('unit_labor_cost')],
            'sales' => ['subtotal' => $money('subtotal'), 'tax_amount' => $money('tax_amount'), 'discount_amount' => $money('discount_amount'), 'total' => $money('total'), 'total_cogs' => $money('total_cogs'), 'gross_profit' => $money('gross_profit', true), 'tax_rate' => ['tax_rate_percent4', 4, 1_000_000, false]],
            'expenses' => ['amount' => $money('amount')],
            'customers' => ['credit_balance' => $money('credit_balance', true)],
            'subscription_plans' => ['price_monthly' => $money('price_monthly')],
            'tenants' => ['tax_rate' => ['tax_rate_percent4', 4, 1_000_000, false], 'default_target_markup' => ['default_target_markup_percent4', 4, 1_000_000, false], 'default_transport_cost' => $money('default_transport_cost'), 'default_labor_cost' => $money('default_labor_cost')],
        ];
    }

    /** @return array{converted:int,blocked:int} */
    public function run(): array
    {
        $counts = ['converted' => 0, 'blocked' => 0];
        foreach (self::columns() as $table => $columns) {
            DB::table($table)->when(in_array($table, ['sales', 'sale_lines', 'sale_batch_allocations', 'expenses'], true) && Schema::hasColumn($table, 'policy_version'), fn ($query) => $query->whereNull('policy_version'))->orderBy('id')->select('id')->chunkById(100, function ($rows) use ($table, $columns, &$counts): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($table, $columns, $row, &$counts): void {
                        $query = DB::table($table)->where('id', $row->id)->lockForUpdate()->select('*');
                        foreach ($columns as $old => $definition) {
                            $query->selectRaw('CAST('.$old.' AS CHAR) AS source_'.$old);
                            if (DB::getDriverName() === 'sqlite') {
                                $query->selectRaw('typeof('.$old.') AS type_'.$old);
                            }
                        }
                        $record = $query->first();
                        if ($table === 'inventory_batch_items' && $record->qty_received !== null) {
                            $source = json_encode(['batch_id' => $record->batch_id, 'product_id' => $record->product_id, 'qty_received' => (string) $record->qty_received, 'qty_remaining' => (string) $record->qty_remaining], JSON_THROW_ON_ERROR);
                            DB::table('numeric_conversion_audits')->insertOrIgnore([
                                'source_table' => $table, 'source_id' => $record->id, 'source_column' => 'legacy_inventory_basis',
                                'target_column' => 'component_pools_and_availability', 'source_hash' => hash('sha256', $source), 'source_text' => $source,
                                'status' => 'blocked', 'reason' => 'legacy_component_pools_and_availability_unproven', 'policy_version' => Exact::POLICY,
                            ]);
                            $counts['blocked']++;
                        }
                        foreach ($columns as $old => [$new, $scale, $max, $signed]) {
                            if ($record->$old === null) {
                                continue;
                            }
                            $source = (string) $record->{'source_'.$old};
                            $hash = hash('sha256', $source);
                            $key = ['source_table' => $table, 'source_id' => $record->id, 'source_column' => $old];
                            $prior = DB::table('numeric_conversion_audits')->where($key)->first();
                            $reason = null;
                            try {
                                if ($prior && $prior->source_hash !== $hash) {
                                    throw new InvalidArgumentException('legacy_source_changed');
                                }
                                if (DB::getDriverName() === 'sqlite' && $record->{'type_'.$old} === 'real') {
                                    throw new InvalidArgumentException('sqlite_real_precision_requires_evidence');
                                }
                                if ($table === 'products' && ! in_array($record->unit, ['pcs', 'kg'], true)) {
                                    throw new InvalidArgumentException('unsupported_legacy_unit');
                                }
                                if (str_ends_with($new, '_milli') && $table !== 'products') {
                                    $productId = $record->product_id ?? null;
                                    if ($table === 'sale_batch_allocations') {
                                        $productId = DB::table('inventory_batch_items')->where('id', $record->inventory_batch_item_id)->value('product_id');
                                    }
                                    $unit = $productId ? DB::table('products')->where('id', $productId)->value('unit') : null;
                                    if (! in_array($unit, ['pcs', 'kg'], true)) {
                                        throw new InvalidArgumentException('legacy_quantity_unit_unproven');
                                    }
                                }
                                $negative = $signed && str_starts_with($source, '-');
                                $value = Exact::parse($negative ? substr($source, 1) : $source, $scale, $max) * ($negative ? -1 : 1);
                                if ($record->$new !== null && (int) $record->$new !== $value) {
                                    throw new InvalidArgumentException('conflicting_partial_conversion');
                                }
                                DB::table($table)->where('id', $record->id)->whereNull($new)->update([$new => $value]);
                            } catch (InvalidArgumentException|OverflowException $exception) {
                                $reason = $exception->getMessage();
                            }
                            DB::table('numeric_conversion_audits')->updateOrInsert($key, [
                                'source_hash' => $prior?->source_hash ?? $hash,
                                'source_text' => $prior?->source_text ?? $source,
                                'target_column' => $new, 'status' => $reason ? 'blocked' : 'converted',
                                'reason' => $reason, 'policy_version' => Exact::POLICY,
                            ]);
                            $counts[$reason ? 'blocked' : 'converted']++;
                        }
                    });
                }
            });
        }

        return $counts;
    }
}
