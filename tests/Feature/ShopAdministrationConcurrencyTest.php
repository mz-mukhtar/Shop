<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryMail;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ShopAdministrationConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Administration races require independent MariaDB processes.');
        }Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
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
        $start = storage_path('admin-start-'.bin2hex(random_bytes(8)));
        $workers = [];
        $readyFiles = [];
        foreach ($inputs as $i => $input) {
            $ready = $start.'.ready-'.$i;
            $readyFiles[] = $ready;
            $worker = new Process([PHP_BINARY, base_path('tests/fixtures/administration-worker.php')], base_path());
            $worker->setInput(json_encode($input + compact('ready', 'start'), JSON_THROW_ON_ERROR));
            $worker->setTimeout(25);
            $worker->start();
            $workers[] = $worker;
        }
        try {
            $deadline = microtime(true) + 20;
            while (count(array_filter($readyFiles, 'is_file')) !== count($inputs)) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Administration workers did not reach barrier.');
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

    public function test_concurrent_invitations_cannot_exceed_last_staff_slot(): void
    {
        $shop = Tenant::factory()->create();
        $snapshot = $shop->plan_snapshot_json;
        $snapshot['max_users'] = 2;
        $shop->forceFill(['plan_snapshot_json' => $snapshot])->save();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $inputs = [];
        foreach (['a', 'b'] as $email) {
            $inputs[] = ['action' => 'invite', 'actor' => $owner->id, 'tenant' => $shop->id, 'email' => $email.'@example.test'];
        }$results = $this->race($inputs);
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertDatabaseCount('staff_invitations', 1);
        $this->assertSame(2, app(PlanEligibility::class)->staffCount($shop));
    }

    public function test_concurrent_owner_deactivation_cannot_remove_final_eligible_owner(): void
    {
        $shop = Tenant::factory()->create();
        $a = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $b = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        $results = $this->race([['action' => 'disable', 'actor' => $a->id, 'target' => $b->id, 'tenant' => $shop->id], ['action' => 'disable', 'actor' => $b->id, 'target' => $a->id, 'tenant' => $shop->id]]);
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertSame(1, User::query()->where('tenant_id', $shop->id)->where('role', 'owner')->where('is_active', true)->whereNotNull('email_verified_at')->count());
    }

    public function test_concurrent_invitation_acceptance_consumes_one_credential_once(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        Mail::fake();
        app(TenantContext::class)->runForUser($owner, fn () => app(ShopAdministration::class)->invite($owner, $shop, ['name' => 'Invited', 'email' => 'race@example.test', 'role' => 'cashier']));
        parse_str(parse_url(Mail::sent(AccountRecoveryMail::class)->last()->resetUrl, PHP_URL_FRAGMENT), $fragment);
        $input = ['action' => 'accept', 'email' => 'race@example.test', 'token' => $fragment['token']];
        $results = $this->race([$input, $input]);
        $this->assertCount(1, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertDatabaseCount('account_links', 0);
        $this->assertDatabaseHas('staff_invitations', ['status' => 'accepted']);
    }

    public function test_concurrent_duplicate_provisioning_creates_one_shop_and_one_invitation(): void
    {
        $actor = User::factory()->superAdmin()->create(['is_platform_admin' => true]);
        $plan = SubscriptionPlan::factory()->create(['max_users' => 3]);
        $input = ['action' => 'provision', 'actor' => $actor->id, 'payload' => ['operation_key' => (string) Str::uuid(), 'name' => 'Race shop', 'slug' => 'race-shop', 'owner_name' => 'Owner', 'owner_email' => 'owner@example.test', 'plan_id' => $plan->id, 'ends_at' => null]];
        $results = $this->race([$input, $input]);
        $this->assertCount(2, array_filter($results, fn (array $result): bool => $result['ok']));
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('staff_invitations', 1);
        $this->assertSame(1, array_sum(array_column($results, 'mail_count')));
    }
}
