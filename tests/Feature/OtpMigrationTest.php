<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OtpMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        parent::tearDown();
    }

    public function test_forward_upgrade_preserves_accounts_and_invalidates_unknown_legacy_delivery(): void
    {
        Schema::dropAllTables();
        $securityPath = null;
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (str_contains($path, 'secure_otp_challenges')) {
                $securityPath = $path;
            } else {
                (require $path)->up();
            }
        }
        $user = User::factory()->unverified()->create();
        $passwordHash = $user->password;
        DB::table('otp_codes')->insert([
            'user_id' => $user->id, 'target_email_or_phone' => $user->email, 'purpose' => 'verify_email',
            'code' => '012345', 'expires_at' => now()->addMinutes(10), 'attempts' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        (require $securityPath)->up();

        $column = collect(Schema::getColumns('otp_codes'))->firstWhere('name', 'code');
        if (DB::getDriverName() === 'mysql') {
            $this->assertMatchesRegularExpression('/varchar\s*\(\s*255\s*\)/i', $column['type']);
        } else {
            $this->assertSame('varchar', $column['type']);
        }
        $legacy = OtpCode::query()->sole();
        $this->assertSame('012345', $legacy->code);
        $this->assertNotNull($legacy->invalidated_at);
        $this->assertSame('failed', $legacy->delivery_status);
        $this->assertSame($passwordHash, $user->fresh()->password);
        $this->assertFalse(app(OtpService::class)->verify($user->email, '012345'));
        config(['ethionext.otp.delivery' => 'email']);
        Mail::fake();
        app(OtpService::class)->generate($user->email);
        Mail::assertSent(OtpMail::class, 1);
        $current = OtpCode::query()->latest('id')->first();
        $this->assertTrue(Hash::check(Mail::sent(OtpMail::class)->last()->plainCode, $current->code));
        $this->assertGreaterThan(6, strlen($current->code));
        $this->assertSame('sent', $current->delivery_status);
        if (DB::getDriverName() === 'mysql') {
            $this->assertStringContainsString('STRICT', DB::selectOne('SELECT @@sql_mode AS mode')->mode);
        }
    }

    public function test_test_bootstrap_rejects_persistent_database_configuration_before_booting_app(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "tests/bootstrap.php";'], base_path(), [
            'APP_ENV' => 'testing', 'ETHIONEXT_TEST_MYSQL' => '0', 'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => database_path('database.sqlite'),
        ]);
        $process->run();
        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('isolated SQLite :memory:', $process->getErrorOutput().$process->getOutput());
    }
}
