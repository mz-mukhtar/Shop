<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Exact;
use App\Support\PlanEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerReturns
{
    public function __construct(public RetailLedger $ledger, private ReturnValuation $valuation, private PlanEligibility $plans) {}

    public function settings(): array
    {
        $json = $this->ledger->table('return_settings_events')->latest('id')->value('selected');

        return $json ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : ['mode' => 'two', 'staff' => []];
    }

    public function manage(User $actor, string $key, array $selected): array
    {
        $selected = Validator::make($selected, ['mode' => 'required|in:one,two', 'staff' => 'present|array|list|max:500', 'staff.*' => 'required|distinct|integer|min:1'])->validate();
        $selected['staff'] = array_map('intval', $selected['staff']);
        sort($selected['staff']);

        return $this->ledger->run($actor, 'returns.settings', $key, $selected, fn (User $actor) => abort_unless($this->ledger->access->allows($actor, 'shop.settings.update'), 403), function (User $actor, Tenant $tenant) use ($selected): int {
            abort_unless($this->ledger->table('users')->whereIn('id', $selected['staff'])->where('is_active', true)->whereNotNull('email_verified_at')->whereIn('role', ['storekeeper', 'manager'])->count() === count($selected['staff']), 422, 'retail.invalid');

            return DB::table('return_settings_events')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'previous' => json_encode($this->settings()), 'selected' => json_encode($selected), 'changed_at' => now('UTC')]);
        });
    }

    public function eligible(User $actor, string $mode, bool $approve = false): bool
    {
        $delegated = $actor->role === 'storekeeper';
        if (! $this->ledger->access->allows($actor, $delegated ? 'sales.delegated_refund' : 'sales.refund', null, true)) {
            return false;
        }
        if ($actor->role === 'owner') {
            return true;
        }
        if ($mode === 'two') {
            return ! $delegated && $actor->role === 'manager';
        }
        if (! $approve && ! $delegated) {
            return true;
        }

        return in_array($actor->id, $this->settings()['staff'], true);
    }

    public function sale(int $id, User $actor): object
    {
        $sale = $this->ledger->table('sales')->where('policy_version', Exact::POLICY)->find($id) ?? abort(404);
        $tenant = $actor->tenant;
        abort_if($this->plans->expired($tenant) && $sale->sold_at >= $tenant->assignment_ends_at->utc()->toDateTimeString(), 403);

        return $sale;
    }

    public function record(int $id): object
    {
        return $this->ledger->table('customer_returns')->find($id) ?? abort(404);
    }

    private function data(array $input): array
    {
        return Validator::make($input, [
            'reason' => 'required|string|max:300', 'evidence' => 'required|string|max:400', 'session' => 'nullable|integer|min:1',
            'items' => 'required|array|list|min:1|max:100', 'items.*' => 'array:line,quantity,disposition,allocation,destination',
            'items.*.line' => 'required|integer|min:1', 'items.*.quantity' => 'required|string|max:24', 'items.*.disposition' => 'required|in:pending,nonresellable,resellable',
            'items.*.allocation' => 'nullable|integer|min:1', 'items.*.destination' => 'nullable|in:original,linked',
        ])->validate();
    }

    private function hash(int $id, int $sale, string $mode, int $version, array $data, array $quote): string
    {
        return hash('sha256', json_encode([ReturnValuation::POLICY, $this->ledger->context->requireId(), $id, $sale, $mode, $version, $data, $quote], JSON_THROW_ON_ERROR));
    }

    public function act(User $actor, string $action, int $id, array $input): array
    {
        $key = $input['operation_key'] ?? '';
        $edit = in_array($action, ['request', 'edit'], true);
        $version = $action === 'request' ? 1 : (int) Validator::make($input, ['version' => 'required|integer|min:1'])->validate()['version'];
        $data = $edit ? $this->data($input) : [];

        return $this->ledger->run($actor, 'returns.'.$action, $key, [$id, $version, $data], function (User $user) use ($id, $action): void {
            $record = $action === 'request' ? null : $this->record($id);
            $mode = $record?->mode ?? $this->settings()['mode'];
            abort_unless($this->eligible($user, $mode, in_array($action, ['approve', 'post'], true)), 403);
            if ($action === 'edit') {
                abort_unless((int) $record->requester_id === $user->id, 403);
            }
            if ($action === 'approve' && $mode === 'two') {
                abort_if((int) $record->requester_id === $user->id, 403);
            }
            if ($action === 'post') {
                abort_unless((int) $record->approver_id === $user->id, 403);
            }
            $this->sale($record?->sale_id ?? $id, $user);
        }, function (User $user, Tenant $tenant, int $operation) use ($action, $id, $version, $data, $edit): int {
            $r = $action === 'request' ? null : $this->record($id);
            $saleId = (int) ($r?->sale_id ?? $id);
            if ($r) {
                abort_unless((int) $r->version === $version && $r->status !== 'posted', 409, 'retail.state');
            }
            $table = $this->ledger->table('customer_returns')->where('id', $id);
            if ($edit) {
                $quote = $this->valuation->quote($saleId, $data);
                $fields = ['request_data' => json_encode($data), 'proposal' => json_encode($quote), 'status' => in_array('pending', array_column($data['items'], 'disposition'), true) ? 'inspection' : 'requested',
                    'approver_id' => null, 'approved_at' => null, 'approved_hash' => null, 'refund_minor' => $quote['refund'], 'tax_minor' => $quote['tax'], 'reversed_cogs_minor' => $quote['cogs'], 'bridge_cost4' => $quote['bridge']];
                if ($r) {
                    $table->update($fields + ['version' => $version + 1]);

                    return $id;
                }

                return DB::table('customer_returns')->insertGetId($fields + ['tenant_id' => $tenant->id, 'mode' => $this->settings()['mode'], 'sale_id' => $saleId, 'requester_id' => $user->id, 'policy_version' => ReturnValuation::POLICY, 'requested_at' => now('UTC')]);
            }
            $requester = User::query()->where('tenant_id', $tenant->id)->findOrFail($r->requester_id);
            abort_unless($this->eligible($requester, $r->mode), 403);
            $data = json_decode($r->request_data, true, flags: JSON_THROW_ON_ERROR);
            $quote = $this->valuation->quote($saleId, $data);
            abort_unless($quote == json_decode($r->proposal, true, flags: JSON_THROW_ON_ERROR), 409, 'retail.return_changed');
            $hash = $this->hash($id, $saleId, $r->mode, $version, $data, $quote);
            if ($action === 'approve') {
                abort_unless($r->status === 'requested', 409, 'retail.inspection_required');
                $table->update(['approver_id' => $user->id, 'approved_at' => now('UTC'), 'approved_hash' => $hash, 'status' => 'approved']);

                return $id;
            }
            abort_unless($r->status === 'approved' && hash_equals($r->approved_hash, $hash), 409, 'retail.return_changed');
            $entry = null;
            if ($quote['refund'] > 0) {
                $session = $this->ledger->table('cash_sessions')->whereNull('closed_at')->lockForUpdate()->find($data['session'] ?? 0) ?? abort(409, 'retail.funding');
                $entry = $this->ledger->entry($user, $session->id, $operation, 'refund', -$quote['refund'], 'Return '.$id);
            }
            $this->valuation->settle($id, $user->id, $operation, $quote);
            $table->update(['poster_id' => $user->id, 'posted_at' => now('UTC'), 'status' => 'posted', 'cash_entry_id' => $entry]);

            return $id;
        });
    }
}
