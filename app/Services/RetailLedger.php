<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\Exact;
use App\Support\TenantContext;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

class RetailLedger
{
    public function __construct(public TenantContext $context, public Capabilities $access) {}

    public function table(string $name): Builder
    {
        return DB::table($name)->where('tenant_id', $this->context->requireId());
    }

    public function scope(User $actor, ?int $cashier = null): Sale
    {
        return (new Sale)->forceFill(['tenant_id' => $this->context->requireId(), 'user_id' => $cashier ?? $actor->id]);
    }

    public function money(mixed $input): int
    {
        try {
            return Exact::parse($input, 2, Exact::MONEY_MAX);
        } catch (InvalidArgumentException|OverflowException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
    }

    /** The authorize callback runs on first execution and replay under the tenant lock. */
    public function run(User $user, string $kind, string $key, array $meaning, Closure $authorize, Closure $write): array
    {
        Validator::make(['key' => $key], ['key' => 'required|uuid'])->validate();
        abort_unless(in_array($kind, ['till.create', 'cash.open', 'cash.close', 'cash.review', 'cash.in', 'cash.out', 'sale.post', 'returns.settings', 'returns.request', 'returns.edit', 'returns.approve', 'returns.post', 'customer.save', 'expense.record', 'expense.reverse'], true), 400);

        return DB::transaction(function () use ($user, $kind, $key, $meaning, $authorize, $write): array {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->context->requireId());
            $key = strtolower($key);
            $existing = $this->table('tenant_operations')->where('operation_key', $key)->lockForUpdate()->first();
            $actor = User::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($user->id);
            abort_unless($actor->is_active && $actor->hasVerifiedEmail() && $actor->session_version === $user->session_version && $tenant->status === 'active', 403);
            $authorize($actor, $tenant, $existing !== null);
            $hash = hash('sha256', json_encode([$tenant->id, $actor->id, $kind, $meaning], JSON_THROW_ON_ERROR));
            $moneyConfirmation = in_array($kind, ['cash.in', 'cash.out', 'expense.record', 'expense.reverse'], true);
            if ($existing) {
                abort_unless($existing->kind === $kind && hash_equals($existing->payload_hash, $hash) && $existing->result_id, 409, 'inventory.key_conflict');

                return ['id' => (int) $existing->result_id, 'replay' => true] + ($moneyConfirmation ? ['operation_id' => (int) $existing->id] : []);
            }
            $operation = DB::table('tenant_operations')->insertGetId(['tenant_id' => $tenant->id, 'operation_key' => $key, 'actor_id' => $actor->id, 'kind' => $kind, 'payload_hash' => $hash, 'created_at' => now('UTC')]);
            try {
                $id = $write($actor, $tenant, $operation);
            } catch (InvalidArgumentException|OverflowException $e) {
                throw ValidationException::withMessages(['operation' => $e->getMessage()]);
            }
            $this->table('tenant_operations')->where('id', $operation)->update(['result_id' => $id]);

            return ['id' => $id, 'replay' => false] + ($moneyConfirmation ? ['operation_id' => $operation] : []);
        }, 3);
    }

    public function ticket(Request $request, array $payload): string
    {
        return Crypt::encryptString(json_encode([
            'actor' => $request->user()->id,
            'tenant' => $this->context->requireId(),
            'path' => $request->path(),
            'payload' => $payload,
        ], JSON_THROW_ON_ERROR));
    }

    public function restoreSubmission(Request $request): void
    {
        if (! $request->has('ticket')) {
            return;
        }
        $request->validate(['ticket' => 'required|string|max:12000']);
        try {
            $ticket = json_decode(Crypt::decryptString($request->string('ticket')->toString()), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(422, 'retail.invalid');
        }
        abort_unless(($ticket['actor'] ?? null) === $request->user()->id
            && ($ticket['tenant'] ?? null) === $this->context->requireId()
            && ($ticket['path'] ?? null) === $request->path(), 403);
        $request->replace($ticket['payload']);
    }

    public function expected(int $session): int
    {
        return (int) $this->table('cash_entries')->where('session_id', $session)->sum('amount_minor');
    }

    public function entry(User $user, int $session, int $operation, string $kind, int $minor, ?string $reason = null): int
    {
        $next = $this->expected($session) + $minor;
        abort_if($next < 0 || $next > Exact::MONEY_MAX, 409, 'retail.cash_limit');

        return DB::table('cash_entries')->insertGetId(['tenant_id' => $this->context->requireId(), 'session_id' => $session, 'operation_id' => $operation, 'actor_id' => $user->id, 'kind' => $kind, 'amount_minor' => $minor, 'reason' => $reason, 'posted_at' => now('UTC')]);
    }

    public function drawer(User $user, string $action, array $data): array
    {
        $capability = match ($action) {
            'till.create' => 'cash.tills.manage','cash.open','cash.close' => 'cash.session.open_close',
            'cash.review' => 'cash.review','cash.in','cash.out' => 'cash.move',default => abort(404),
        };
        $key = $data['operation_key'];
        unset($data['operation_key']);
        $amount = isset($data['amount']) ? $this->money($data['amount']) : null;
        unset($data['amount']);
        $data['minor'] = $amount;
        $authorize = function (User $actor) use ($capability, $data, $action): void {
            $cashier = isset($data['session']) ? $this->table('cash_sessions')->where('id', $data['session'])->firstOrFail()->user_id : $actor->id;
            abort_unless($this->access->allows($actor, $capability, $this->scope($actor, $cashier), in_array($action, ['cash.close', 'cash.review'], true)), 403);
        };

        return $this->run($user, $action, $key, $data, $authorize, function (User $actor, Tenant $tenant, int $op) use ($data, $action, $amount): int {
            if ($action === 'till.create') {
                abort_if($this->table('cash_tills')->where('name', $data['name'])->exists(), 409, 'retail.duplicate');

                return DB::table('cash_tills')->insertGetId(['tenant_id' => $tenant->id, 'name' => $data['name']]);
            }
            if ($action === 'cash.open') {
                $till = $this->table('cash_tills')->lockForUpdate()->find($data['till']) ?? abort(404);
                abort_if($this->table('cash_sessions')->whereNull('closed_at')->where(fn ($q) => $q->where('till_id', $till->id)->orWhere('user_id', $actor->id))->exists(), 409, 'retail.busy');
                $session = DB::table('cash_sessions')->insertGetId(['tenant_id' => $tenant->id, 'user_id' => $actor->id, 'till_id' => $till->id, 'opened_at' => now('UTC'), 'opening_minor' => $amount]);
                $this->entry($actor, $session, $op, 'opening', $amount);

                return $session;
            }
            $session = $this->table('cash_sessions')->lockForUpdate()->find($data['session']) ?? abort(404);
            $target = $this->table('cash_sessions')->where('id', $session->id);
            if ($action === 'cash.review') {
                abort_unless($session->closed_at && ! $session->reviewed_at, 409, 'retail.state');
                $target->update(['reviewed_by' => $actor->id, 'reviewed_at' => now('UTC')]);
            } else {
                abort_if($session->closed_at, 409, 'retail.state');
                if ($action === 'cash.close') {
                    $expected = $this->expected($session->id);
                    $target->update(['expected_minor' => $expected, 'counted_minor' => $amount, 'variance_minor' => $amount - $expected, 'closed_by' => $actor->id, 'closed_at' => now('UTC')]);
                } else {
                    abort_unless($amount > 0, 422, 'retail.positive');
                    $this->entry($actor, $session->id, $op, $action, $action === 'cash.out' ? -$amount : $amount, $data['reason']);
                }
            }

            return $session->id;
        });
    }
}
