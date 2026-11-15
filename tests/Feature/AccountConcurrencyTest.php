<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryMail;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AccountConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Recovery lock races require disposable MariaDB.');
        }
        Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    /** @return list<array{ok: bool}> */
    private function race(string $action, string $email, string $token = ''): array
    {
        $start = storage_path('account-start-'.bin2hex(random_bytes(8)));
        $workers = [];
        $readyFiles = [];
        for ($i = 0; $i < 2; $i++) {
            $ready = $start.'.ready-'.$i;
            $readyFiles[] = $ready;
            $worker = new Process([PHP_BINARY, base_path('tests/fixtures/account-worker.php')], base_path());
            $worker->setInput(json_encode(compact('action', 'email', 'token', 'start', 'ready'), JSON_THROW_ON_ERROR));
            $worker->setTimeout(20);
            $worker->start();
            $workers[] = $worker;
        }
        try {
            $deadline = microtime(true) + 15;
            while (count(array_filter($readyFiles, 'is_file')) !== 2) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Account workers did not reach barrier.');
                }
                usleep(1000);
                clearstatcache();
            }
            touch($start);
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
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
    }

    public function test_simultaneous_reset_consumes_one_link_exactly_once(): void
    {
        $user = User::factory()->create();
        Mail::fake();
        app(AccountLinks::class)->sendReset($user->email);
        parse_str(parse_url(Mail::sent(AccountRecoveryMail::class)->last()->resetUrl, PHP_URL_FRAGMENT), $fragment);
        $results = $this->race('reset', $user->email, $fragment['token']);
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertSame(2, $user->fresh()->session_version);
        $this->assertDatabaseCount('account_links', 0);
    }

    public function test_simultaneous_recovery_sends_share_one_durable_cooldown_slot(): void
    {
        $user = User::factory()->create();
        $results = $this->race('send', $user->email);
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertDatabaseCount('account_links', 1);
        $this->assertDatabaseCount('account_link_budgets', 1);
        $this->assertSame('sent', DB::table('account_links')->value('delivery_status'));
    }
}
