<?php

namespace App\Services;

use App\Models\User;
use App\Support\Exact;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OwnerReports
{
    public const ZONE = 'Africa/Addis_Ababa';

    public function __construct(private RetailLedger $ledger) {}

    public function period(array $input): array
    {
        $today = CarbonImmutable::now(self::ZONE)->toDateString();
        $dates = Validator::make(['from' => $input['from'] ?? $today, 'to' => $input['to'] ?? $input['from'] ?? $today], ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'])->validate();
        $first = CarbonImmutable::parse($dates['from'], self::ZONE)->startOfDay();
        $end = CarbonImmutable::parse($dates['to'], self::ZONE)->addDay()->startOfDay();
        abort_if($first->diffInDays($end) > 366, 422, 'retail.date_range');

        return $dates + ['start' => $first->utc()->toDateTimeString(), 'end' => $end->utc()->toDateTimeString()];
    }

    /** Retail postings for one tenant acquire the tenant lock before allocating an operation ID. */
    public function snapshot(User $actor, array $input): array
    {
        $period = $this->period($input);
        abort_unless($this->ledger->access->allows($actor, 'reports.sales')
            || $this->ledger->access->allows($actor, 'reports.financial')
            || $this->ledger->access->allows($actor, 'reports.inventory'), 403);
        $token = $input['snapshot'] ?? null;
        if ($token !== null) {
            abort_unless(is_string($token) && strlen($token) <= 2048, 422);
            try {
                $boundary = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                abort(422);
            }
            abort_unless($boundary['tenant'] === $actor->tenant_id && $boundary['actor'] === $actor->id, 403);
            abort_unless($boundary['from'] === $period['from'] && $boundary['to'] === $period['to'], 422);
        } else {
            $boundary = ['tenant' => $actor->tenant_id, 'actor' => $actor->id, 'from' => $period['from'], 'to' => $period['to'],
                'last' => (int) $this->ledger->table('tenant_operations')->max('id'), 'at' => now(self::ZONE)->format('Y-m-d H:i:s')];
            $token = Crypt::encryptString(json_encode($boundary, JSON_THROW_ON_ERROR));
        }

        return $period + ['last' => $boundary['last'], 'at' => $boundary['at'], 'snapshot' => $token];
    }

    public function results(array $period, string ...$kinds): Builder
    {
        return $this->ledger->table('tenant_operations')->whereIn('kind', $kinds)
            ->where('id', '<=', $period['last'])->select('result_id');
    }

    public function detail(Request $request, string $kind, int $id): ?array
    {
        if (! $request->has('snapshot')) {
            return null;
        }
        $period = $this->snapshot($request->user(), $request->query());
        $records = $this->data($request->user(), $period)['records'];
        abort_unless($records && $records->where('kind', $kind)->where('id', $id)->exists(), 404);

        return $period;
    }

    public function parameters(array $period): array
    {
        return array_intersect_key($period, array_flip(['from', 'to', 'snapshot']));
    }

    private function during(string $table, string $column, array $period): Builder
    {
        return $this->ledger->table($table)->where($column, '>=', $period['start'])->where($column, '<', $period['end']);
    }

    public function data(User $actor, array $period): array
    {
        $can = fn (string $cap): bool => $this->ledger->access->allows($actor, $cap);
        $sales = $can('reports.sales');
        $inventory = $can('reports.inventory');
        $finance = $can('reports.financial');
        $cost = $can('costs.view');
        abort_unless($sales || $inventory || $finance, 403);
        $totals = [];
        $units = [];
        $legacy = false;
        $records = null;
        if ($sales) {
            $all = $this->during('sales', 'sold_at', $period);
            $legacy = (clone $all)->whereNull('policy_version')->exists();
            $sold = $all->where('policy_version', Exact::POLICY)->whereIn('id', $this->results($period, 'sale.post'));
            $returned = $this->during('customer_returns', 'posted_at', $period)->where('status', 'posted')->whereIn('id', $this->results($period, 'returns.post'));
            $gross = (int) (clone $sold)->sum('total_minor');
            $refund = (int) (clone $returned)->sum('refund_minor');
            $tax = (int) (clone $sold)->sum('tax_amount_minor') - (int) (clone $returned)->sum('tax_minor');
            $net = $gross - $refund - $tax;
            $cash = $this->during('cash_entries', 'posted_at', $period)->where('operation_id', '<=', $period['last']);
            $closed = $this->during('cash_sessions', 'closed_at', $period)->whereIn('id', $this->results($period, 'cash.close'));
            $totals = ['gross' => $gross, 'refunds' => $refund, 'after_refunds' => $gross - $refund, 'net_tax' => $tax, 'net_sales' => $net, 'retained' => (int) (clone $cash)->where('kind', 'sale')->sum('amount_minor'),
                'cash_after_refunds' => (int) (clone $cash)->whereIn('kind', ['sale', 'refund'])->sum('amount_minor'), 'variance' => (int) (clone $closed)->sum('variance_minor')];
            if ($cost) {
                $cogs = (int) (clone $sold)->sum('total_cogs_minor') - (int) (clone $returned)->sum('reversed_cogs_minor');
                $totals += ['net_cogs' => $cogs, 'gross_profit' => $net - $cogs];
                $bridge = (int) $this->ledger->table('sale_lines')->whereIn('sale_id', (clone $sold)->select('id'))->sum('rounding_bridge_cost4') - (int) (clone $returned)->sum('bridge_cost4');
                $totals['bridge_cost4'] = $bridge;
            }
            $records = (clone $sold)->selectRaw("id, reference_no AS label, sold_at AS moment, total_minor AS amount, 'sale' AS kind")
                ->unionAll((clone $returned)->selectRaw("id, NULL AS label, posted_at AS moment, -refund_minor AS amount, 'refund' AS kind"))
                ->unionAll($closed->selectRaw("id, NULL AS label, closed_at AS moment, variance_minor AS amount, 'close' AS kind"));
        }
        if ($finance) {
            $expenses = $this->ledger->table('expenses')->whereBetween('expense_date', [$period['from'], $period['to']]);
            $legacy = $legacy || (clone $expenses)->whereNull('policy_version')->exists();
            $expenses->whereNotNull('policy_version')->whereIn('id', $this->results($period, 'expense.record', 'expense.reverse'));
            $netExpenses = (int) (clone $expenses)->whereNull('reversal_of')->sum('amount_minor') - (int) (clone $expenses)->whereNotNull('reversal_of')->sum('amount_minor');
            $totals['expenses'] = $netExpenses;
            if (isset($totals['gross_profit'])) {
                $totals['after_expenses'] = $totals['gross_profit'] - $netExpenses;
            }
            $expenseRows = (clone $expenses)->selectRaw("id,title AS label,posted_at AS moment,CASE WHEN reversal_of IS NULL THEN amount_minor ELSE -amount_minor END AS amount,'expense' AS kind");
            $records = $records ? $records->unionAll($expenseRows) : $expenseRows;
        }
        if ($inventory) {
            $tenant = $this->ledger->context->requireId();
            $items = DB::table('inventory_batch_items as i')->join('inventory_batches as b', 'b.id', '=', 'i.batch_id')->where('i.tenant_id', $tenant)->whereColumn('b.tenant_id', 'i.tenant_id')->where('b.posting_status', 'posted')->whereNotNull('b.available_at')
                ->selectRaw("i.unit_snapshot as unit, SUM(i.qty_remaining_milli) as on_hand, SUM(CASE WHEN i.stock_status='saleable' THEN i.qty_remaining_milli ELSE 0 END) as available");
            if ($cost) {
                $items->selectRaw('SUM(i.purchase_remaining_cost4+i.transport_remaining_cost4+i.labor_remaining_cost4) as value_cost4');
            }
            $units = $items->groupBy('i.unit_snapshot')->orderBy('i.unit_snapshot')->get();
            $legacy = $legacy || $this->ledger->table('inventory_batch_items')->where('stock_status', 'legacy')->where('qty_remaining', '>', 0)->exists();
        }

        return ['totals' => $totals, 'units' => $units, 'legacy' => $legacy, 'records' => $records ? DB::query()->fromSub($records, 'events')->orderByDesc('moment')->orderBy('kind')->orderByDesc('id') : null];
    }
}
