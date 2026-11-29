<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CatalogCsv;
use App\Services\CustomerReturns;
use App\Services\OwnerReports;
use App\Services\RetailLedger;
use App\Support\Exact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShopRecordsController extends Controller
{
    public function __construct(private RetailLedger $ledger) {}

    private function check(User $actor, string $cap): void
    {
        abort_unless($this->ledger->access->allows($actor, $cap), 403);
    }

    private function export(string $filename, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($stream, array_map(CatalogCsv::safeCell(...), $row), ',', '"', '');
            }
            fclose($stream);
        }, $filename, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function customers(Request $request): Response|JsonResponse|StreamedResponse
    {
        $actor = $request->user();
        $this->check($actor, 'customers.view');
        $term = $request->validate(['q' => 'nullable|string|max:120', 'page' => 'nullable|integer|between:1,100000'])['q'] ?? '';
        $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query = $this->ledger->table('customers')->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("phone LIKE ? ESCAPE '!'", [$like]))->orderBy('name')->orderBy('id');
        if ($request->routeIs('shop.customers.export')) {
            $this->check($actor, 'customers.export');
            $rows = function () use ($query): iterable {
                yield ['Name', 'Phone'];
                foreach ($query->select(['name', 'phone'])->cursor() as $r) {
                    yield [$r->name, $r->phone];
                }
            };

            return $this->export('customers.csv', $rows());
        }
        $lookup = $request->routeIs('shop.customers.lookup');
        $page = $query->simplePaginate(20, $lookup ? ['id', 'name'] : ['id', 'name', 'phone', 'lock_version'])->withQueryString();
        if ($lookup) {
            return response()->json(['items' => $page->items(), 'more' => $page->hasMorePages()]);
        }

        return Inertia::render('Shop/Records/Customers', ['records' => $page, 'query' => $term, 'canEdit' => $this->ledger->access->allows($actor, 'customers.manage'), 'canExport' => $this->ledger->access->allows($actor, 'customers.export')]);
    }

    public function customer(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:40', 'version' => $id ? 'required|integer|min:1' : 'prohibited']);
        $result = $this->ledger->run($request->user(), 'customer.save', $request->input('operation_key', ''), [$id, $data], fn (User $u) => $this->check($u, 'customers.manage'), function (User $u, Tenant $tenant) use ($data, $id): int {
            $values = ['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'updated_at' => now('UTC')];
            if (! $id) {
                return DB::table('customers')->insertGetId($values + ['tenant_id' => $tenant->id, 'created_at' => now('UTC')]);
            }
            $customer = $this->ledger->table('customers')->lockForUpdate()->find($id) ?? abort(404);
            abort_unless((int) $customer->lock_version === (int) $data['version'], 409, 'retail.state');
            $this->ledger->table('customers')->where('id', $id)->update($values + ['lock_version' => $customer->lock_version + 1]);

            return $id;
        });

        return response()->json($result);
    }

    public function expenses(Request $request, OwnerReports $reports): Response
    {
        $actor = $request->user();
        $this->check($actor, 'expenses.view');
        $detail = $reports->detail($request, 'expense', (int) $request->query('id'));
        $period = $detail ?? $reports->period($request->query());
        $rows = $this->ledger->table('expenses')->whereBetween('expense_date', [$period['from'], $period['to']])->whereNotNull('policy_version')->select(['id', 'title', 'expense_date', 'notes', 'amount_minor', 'actor_id', 'reversal_of'])
            ->selectSub(DB::table('expenses as reversed')->whereColumn('reversed.tenant_id', 'expenses.tenant_id')->whereColumn('reversed.reversal_of', 'expenses.id')->when($detail, fn ($q) => $q->whereIn('reversed.id', $reports->results($period, 'expense.reverse')))->select('id'), 'reversed_by')
            ->when($request->filled('id'), fn ($q) => $q->where('id', (int) $request->query('id')))->orderByDesc('expense_date')->orderByDesc('id')->simplePaginate(20)->withQueryString();

        return Inertia::render('Shop/Records/Expenses', ['reportUrl' => $detail ? route('shop.reports.index', $reports->parameters($period)) : null, 'scopeKey' => $actor->tenant_id.'-'.$actor->id, 'period' => $period, 'today' => CarbonImmutable::now(OwnerReports::ZONE)->toDateString(), 'records' => $rows, 'canRecord' => ! $detail && $this->ledger->access->allows($actor, 'expenses.record'), 'canReverse' => ! $detail && $this->ledger->access->allows($actor, 'expenses.reverse')]);
    }

    public function expense(Request $request, ?int $id = null): JsonResponse
    {
        $this->ledger->restoreSubmission($request);
        $today = CarbonImmutable::now(OwnerReports::ZONE)->toDateString();
        $data = $request->validate($id ? ['reason' => 'required|string|max:240'] : ['title' => 'required|string|max:120', 'reason' => 'required|string|max:240', 'amount' => 'required|string|max:22', 'date' => 'required|date_format:Y-m-d|before_or_equal:'.$today]);
        $kind = $id ? 'expense.reverse' : 'expense.record';
        if ($request->boolean('prepare')) {
            $this->check($request->user(), $id ? 'expenses.reverse' : 'expenses.record');
            $key = $request->validate(['operation_key' => 'required|uuid']);

            return response()->json(['ticket' => $this->ledger->ticket($request, $data + $key)]);
        }
        $result = $this->ledger->run($request->user(), $kind, $request->input('operation_key', ''), [$id, $data], fn (User $u) => $this->check($u, $id ? 'expenses.reverse' : 'expenses.record'), function (User $u, Tenant $tenant) use ($id, $today, $data): int {
            $original = $id ? ($this->ledger->table('expenses')->whereNotNull('policy_version')->lockForUpdate()->find($id) ?? abort(404)) : null;
            abort_if($original && ($original->reversal_of !== null || $this->ledger->table('expenses')->where('reversal_of', $id)->exists()), 409, 'retail.state');
            $amount = $original?->amount_minor ?? $this->ledger->money($data['amount']);
            abort_unless($amount > 0, 422, 'retail.positive');

            return DB::table('expenses')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $u->id, 'reversal_of' => $id, 'policy_version' => Exact::POLICY, 'posted_at' => now('UTC'), 'expense_date' => $original ? $today : $data['date'],
                'amount_minor' => $amount, 'amount' => Exact::format($amount, 2), 'title' => $original?->title ?? $data['title'], 'category' => 'operating', 'notes' => $data['reason']]);
        });

        return response()->json($result);
    }

    public function reports(Request $request, OwnerReports $reports): Response|StreamedResponse
    {
        $actor = $request->user();
        if ($request->routeIs('shop.reports.export')) {
            $this->check($actor, 'reports.export');
        }
        $period = $reports->snapshot($actor, $request->query());
        $parameters = $reports->parameters($period);
        $data = $reports->data($actor, $period);
        $records = $data['records'];
        if ($request->routeIs('shop.reports.export')) {
            $rows = function () use ($data, $period, $records): iterable {
                yield ['From', 'To', 'Metric', 'Value', 'Unit'];
                foreach ($data['totals'] as $key => $value) {
                    yield [$period['from'], $period['to'], $key, Exact::format($value, $key === 'bridge_cost4' ? 4 : 2), 'ETB'];
                }
                yield [$period['from'], $period['to'], 'stock_adjustments', 'Unavailable: valuation pending', ''];
                if ($data['legacy']) {
                    yield ['', '', 'legacy', 'Unsupported historical records excluded', ''];
                }
                foreach ($data['units'] as $u) {
                    yield ['Current stock', '', $u->unit, Exact::format((int) $u->on_hand, 3), 'on hand'];
                    yield ['Current stock', '', $u->unit, Exact::format((int) $u->available, 3), 'available'];
                    if (isset($u->value_cost4)) {
                        yield ['Current stock', '', $u->unit, Exact::format((int) $u->value_cost4, 4), 'ETB'];
                    }
                }
                yield ['Posted UTC', 'Kind', 'ID', 'Reference', 'Amount (ETB)'];
                foreach ($records?->lazy(250) ?? [] as $r) {
                    yield [$r->moment, $r->kind, $r->id, $r->label, Exact::format((int) $r->amount, 2)];
                }
            };

            return $this->export('shop-report.csv', $rows());
        }
        $canSale = $this->ledger->access->allows($actor, 'sales.view');
        $canReturn = app(CustomerReturns::class)->eligible($actor, 'two');
        $canExpense = $this->ledger->access->allows($actor, 'expenses.view');
        $canDrawer = $this->ledger->access->allows($actor, 'cash.entries.view', null, true);
        $page = $records?->simplePaginate(25)->appends($parameters)->through(function ($r) use ($parameters, $canSale, $canReturn, $canExpense, $canDrawer) {
            $r->url = match ($r->kind) {
                'sale' => $canSale ? route('shop.sales.receipt', ['id' => $r->id] + $parameters) : null,
                'refund' => $canReturn ? route('shop.returns.index', ['return' => $r->id] + $parameters) : null,
                'close' => $canDrawer ? route('shop.sales.entries', ['id' => $r->id] + $parameters) : null,
                'expense' => $canExpense ? route('shop.expenses.index', ['id' => $r->id] + $parameters) : null,
            };

            return $r;
        });

        return Inertia::render('Shop/Records/Reports', ['period' => $parameters + ['at' => $period['at']], 'canExport' => $this->ledger->access->allows($actor, 'reports.export'), 'canStock' => $this->ledger->access->allows($actor, 'inventory.view'), ...$data, 'records' => $page]);
    }
}
