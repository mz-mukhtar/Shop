<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OtpConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Independent-process OTP row-lock checks require the disposable MariaDB test container.');
        }
        Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    /** @return array<int, array<string, mixed>> */
    private function race(string $action, string $target, string $code = '012345', int $count = 2): array
    {
        $start = storage_path('start-'.bin2hex(random_bytes(8)));
        $workers = [];
        $readyFiles = [];
        for ($i = 0; $i < $count; $i++) {
            $worker = new Process([PHP_BINARY, base_path('tests/fixtures/otp-worker.php')], base_path());
            $ready = $start.'.ready-'.$i;
            $readyFiles[] = $ready;
            $worker->setInput(json_encode(compact('action', 'target', 'code', 'start', 'ready'), JSON_THROW_ON_ERROR));
            $worker->setTimeout(20);
            $worker->start();
            $workers[] = $worker;
        }
        $results = [];
        try {
            $deadline = microtime(true) + 15;
            while (count(array_filter($readyFiles, 'is_file')) !== $count) {
                if (microtime(true) >= $deadline) {
                    throw new \RuntimeException('OTP workers did not reach the shared start barrier.');
                }
                usleep(1000);
                clearstatcache();
            }
            touch($start);
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            foreach ([$start, ...$readyFiles] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }

        return $results;
    }

    public function test_concurrent_sends_reserve_only_one_cooldown_slot(): void
    {
        $user = User::factory()->unverified()->create();
        $results = $this->race('send', $user->email);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => ($r['result'] ?? false) === true));
        $this->assertCount(1, array_filter($results, fn (array $r): bool => ($r['status'] ?? null) === 429));
        $this->assertDatabaseCount('otp_codes', 1);
        $this->assertDatabaseCount('otp_send_budgets', 1);
    }

    public function test_concurrent_verification_consumes_success_once(): void
    {
        $challenge = OtpCode::factory()->create();
        $results = $this->race('verify', $challenge->target_email_or_phone);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => ($r['result'] ?? false) === true));
        $this->assertCount(1, array_filter($results, fn (array $r): bool => ($r['result'] ?? null) === false));
        $this->assertNotNull($challenge->fresh()->verified_at);
        $this->assertNotNull($challenge->user->email_verified_at);
    }

    public function test_parallel_wrong_attempts_cannot_bypass_the_persistent_cap(): void
    {
        $challenge = OtpCode::factory()->create();
        $results = $this->race('verify', $challenge->target_email_or_phone, '999999', 5);
        $this->assertCount(5, array_filter($results, fn (array $r): bool => ($r['result'] ?? null) === false));
        $this->assertSame(3, $challenge->fresh()->attempts);
        $this->assertNull($challenge->fresh()->verified_at);
        $this->assertNull($challenge->user->email_verified_at);
    }
}
