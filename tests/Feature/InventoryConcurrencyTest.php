<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InventoryConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Inventory races require independent MariaDB processes.');
        }
        Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    /** @param list<array<string,mixed>> $inputs @return list<array<string,mixed>> */
    private function race(array $inputs): array
    {
        $start = storage_path('inventory-start-'.bin2hex(random_bytes(8)));
        $workers = [];
        $readyFiles = [];
        foreach ($inputs as $i => $input) {
            $ready = $start.'.ready-'.$i;
            $readyFiles[] = $ready;
            $worker = new Process([PHP_BINARY, base_path('tests/fixtures/inventory-worker.php')], base_path());
            $worker->setInput(json_encode($input + compact('ready', 'start'), JSON_THROW_ON_ERROR));
            $worker->setTimeout(25);
            $worker->start();
            $workers[] = $worker;
        }
        try {
            $deadline = microtime(true) + 20;
            while (count(array_filter($readyFiles, 'is_file')) !== count($inputs)) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Inventory workers did not reach barrier.');
                }usleep(1000);
                clearstatcache();
            }touch($start);
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $this->assertNull($result['context']);
                $results[] = $result;
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }foreach ([$start, ...$readyFiles] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function fixture(): array
    {
        $owner = User::factory()->owner()->create();
        $receiver = User::factory()->create(['tenant_id' => $owner->tenant_id, 'role' => 'storekeeper']);
        $data = $this->withinTenant($owner->tenant, function (): array {
            $supplier = Supplier::factory()->create();
            $product = Product::factory()->create(['unit' => 'kg']);

            return ['operation_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'received_date' => '2026-11-15', 'transport_total' => '0.01', 'labor_total' => '0.02', 'lines' => [['product_id' => $product->id, 'unit' => 'kg', 'quantity' => '0.125', 'unit_purchase_cost' => '80', 'stock_status' => 'saleable']]];
        });
        $receipt = app(TenantContext::class)->runForUser($receiver, fn () => app(InventoryService::class)->draft($receiver, $data));
        $input = ['action' => 'post', 'actor' => $receiver->id, 'receipt' => $receipt->id, 'version' => 1, 'key' => (string) Str::uuid()];

        return [$owner, $receiver, $data, $input];
    }

    private function assertConserved(int $postings): void
    {
        $this->assertDatabaseCount('inventory_batches', $postings);
        $this->assertDatabaseCount('stock_movements', $postings);
        $this->assertSame($postings * 125, (int) DB::table('inventory_batch_items')->sum('qty_remaining_milli'));
        foreach (['purchase' => 100000, 'transport' => 100, 'labor' => 200] as $component => $expected) {
            $this->assertSame($postings * $expected, (int) DB::table('inventory_batch_items')->sum($component.'_remaining_cost4'));
            $this->assertSame($postings * $expected, (int) DB::table('stock_movements')->sum($component.'_delta_cost4'));
        }
        $this->assertSame($postings, DB::table('tenant_operations')->where('kind', 'receipt.post')->count());
    }

    public function test_edit_cancel_and_post_compete_for_one_version(): void
    {
        [, , $payload, $post] = $this->fixture();
        $payload['operation_key'] = (string) Str::uuid();
        $payload['lines'][0]['quantity'] = '2.125';
        $results = $this->race([$post, array_replace($post, ['action' => 'cancel', 'key' => (string) Str::uuid()]),
            array_replace($post, ['action' => 'edit', 'payload' => $payload])]);
        $this->assertCount(1, array_filter($results, fn ($result) => $result['ok']));
        $this->assertCount(2, array_filter($results, fn ($result) => ($result['status'] ?? null) === 409));
        $receipt = DB::table('inventory_receipts')->sole();
        $this->assertSame($results[0]['ok'] ? 'posted' : ($results[1]['ok'] ? 'cancelled' : 'draft'), $receipt->status);
        $this->assertSame(2, (int) $receipt->lock_version);
        $this->assertConserved($results[0]['ok'] ? 1 : 0);
    }

    public function test_duplicate_receipt_and_operation_key_commit_once(): void
    {
        [, , , $input] = $this->fixture();
        $results = $this->race([$input, $input]);
        $this->assertCount(2, array_filter($results, fn ($row) => $row['ok']));
        $this->assertConserved(1);
    }

    public function test_concurrent_receipts_for_one_product_preserve_all_component_values(): void
    {
        [, $receiver, $data, $input] = $this->fixture();
        $data['operation_key'] = (string) Str::uuid();
        $second = app(TenantContext::class)->runForUser($receiver, fn () => app(InventoryService::class)->draft($receiver, $data));
        $other = array_replace($input, ['receipt' => $second->id, 'key' => (string) Str::uuid()]);
        $results = $this->race([$input, $other]);
        $this->assertCount(2, array_filter($results, fn ($row) => $row['ok']));
        $this->assertConserved(2);
    }

    public function test_changed_payload_for_same_operation_key_conflicts(): void
    {
        [, , , $input] = $this->fixture();
        $results = $this->race([$input, array_replace($input, ['version' => 2])]);
        $this->assertCount(1, array_filter($results, fn ($row) => $row['ok']));
        $this->assertConserved(1);
    }

    public function test_receiving_and_platform_suspension_share_tenant_coordination(): void
    {
        [$owner, , , $input] = $this->fixture();
        $platform = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $results = $this->race([$input, ['action' => 'suspend', 'actor' => $platform->id, 'tenant' => $owner->tenant_id]]);
        $this->assertTrue($results[1]['ok']);
        $this->assertConserved($results[0]['ok'] ? 1 : 0);
        $again = $this->race([$input]);
        $this->assertFalse($again[0]['ok']);
    }

    public function test_receiving_and_staff_disable_or_restriction_recheck_current_authority(): void
    {
        [$owner, $receiver, , $input] = $this->fixture();
        $results = $this->race([$input, ['action' => 'disable', 'actor' => $owner->id, 'tenant' => $owner->tenant_id, 'target' => $receiver->id]]);
        $this->assertTrue($results[1]['ok']);
        $this->assertConserved($results[0]['ok'] ? 1 : 0);
        $this->assertFalse($this->race([$input])[0]['ok']);
        $this->assertGreaterThan(1, (int) DB::table('users')->where('id', $receiver->id)->value('session_version'));
    }

    public function test_forced_failure_with_concurrent_retry_leaves_one_complete_posting(): void
    {
        [, , , $input] = $this->fixture();
        $failed = $this->race([array_replace($input, ['action' => 'fail'])]);
        $this->assertFalse($failed[0]['ok']);
        $this->assertSame(500, $failed[0]['status']);
        $this->assertConserved(0);
        $results = $this->race([$input, $input]);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertConserved(1);
    }

    public function test_foreign_tenant_worker_cannot_read_or_post_another_receipt(): void
    {
        [, , , $input] = $this->fixture();
        $foreign = User::factory()->owner()->create();
        $results = $this->race([$input, array_replace($input, ['actor' => $foreign->id])]);
        $this->assertTrue($results[0]['ok']);
        $this->assertFalse($results[1]['ok']);
        $this->assertSame(404, $results[1]['status']);
        $this->assertConserved(1);
        $this->assertSame(0, DB::table('tenant_operations')->where('tenant_id', $foreign->tenant_id)->count());
    }
}
