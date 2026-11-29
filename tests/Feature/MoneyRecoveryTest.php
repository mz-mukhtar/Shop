<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCashSales;
use Tests\TestCase;

class MoneyRecoveryTest extends TestCase
{
    use BuildsCashSales, LazilyRefreshDatabase;

    public function test_recovery_is_bound_to_actor_action_and_original_meaning(): void
    {
        $owner = User::factory()->owner()->create();
        $other = User::factory()->owner()->create();
        $session = $this->open($owner, $owner);
        $path = '/shop/sales/drawer/cash.in';
        $input = ['session' => $session, 'amount' => '20.00', 'reason' => 'Float', 'operation_key' => (string) Str::uuid()];
        $ticket = ['ticket' => $this->postJson($path, $input + ['prepare' => true])->assertOk()->json('ticket')];
        $this->assertDatabaseMissing('cash_entries', ['kind' => 'cash.in']);
        $reference = $this->postJson($path, $ticket)->assertOk()->assertJsonPath('replay', false)->json('operation_id');
        $this->assertIsInt($reference);
        $this->assertDatabaseHas('tenant_operations', ['id' => $reference, 'kind' => 'cash.in', 'operation_key' => $input['operation_key']]);
        $this->postJson('/shop/sales/drawer/cash.out', $ticket)->assertForbidden();
        $this->postJson($path, array_replace($input, ['amount' => '21']))->assertConflict();
        $this->postJson('/shop/sales/drawer/cash.close', ['operation_key' => (string) Str::uuid(), 'session' => $session, 'amount' => '120'])->assertOk();
        $this->postJson($path, $ticket)->assertOk()->assertJsonPath('replay', true)->assertJsonPath('operation_id', $reference);
        $this->assertDatabaseHas('cash_entries', ['actor_id' => $owner->id, 'session_id' => $session, 'amount_minor' => 2000]);
        $this->loginAs($other);
        $this->postJson($path, $ticket)->assertForbidden();
        $this->loginAs($owner);
        $owner->forceFill(['permissions_json' => ['schema_version' => 1, 'denied' => ['cash.move']]])->save();
        $this->loginAs($owner->fresh());
        $this->postJson($path, $ticket)->assertForbidden();
        $this->assertDatabaseCount('cash_entries', 2);
    }
}
