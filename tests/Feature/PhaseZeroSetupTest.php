<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use Database\Seeders\DemoShopSeeder;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class PhaseZeroSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_local_environment_requires_explicit_opt_in_and_preserves_its_key_on_repeat(): void
    {
        $directory = storage_path('framework/testing/local-setup');
        File::ensureDirectoryExists($directory);
        $database = $directory.'/empty database.sqlite';
        File::put($database, '');
        $this->app->useEnvironmentPath($directory);
        $this->app->instance('env', 'local');
        config(['app.key' => null]);

        $this->artisan('shop:init-local', ['--database' => $database])->assertFailed();
        $this->assertFileDoesNotExist($directory.'/.env');
        $this->artisan('shop:init-local', ['--fresh' => true, '--database' => $database])->assertSuccessful();

        $environment = File::get($directory.'/.env');
        $settings = Dotenv::parse($environment);
        $this->assertSame($database, $settings['DB_DATABASE']);
        $this->assertStringStartsWith('base64:', $settings['APP_KEY']);
        $this->assertSame(32, strlen(base64_decode(substr($settings['APP_KEY'], 7), true)));
        $this->assertSame('', File::get($database));

        $this->artisan('shop:init-local', ['--fresh' => true, '--database' => $database])->assertSuccessful();

        $this->assertSame($environment, File::get($directory.'/.env'));
    }

    public function test_local_environment_refuses_to_select_a_populated_database(): void
    {
        $directory = storage_path('framework/testing/populated');
        File::ensureDirectoryExists($directory);
        $database = $directory.'/existing.sqlite';
        File::put($database, 'preserve existing content');
        $this->app->useEnvironmentPath($directory);
        $this->app->instance('env', 'local');
        config(['app.key' => null]);

        $this->artisan('shop:init-local', ['--fresh' => true, '--database' => $database])->assertFailed();

        $this->assertFileDoesNotExist($directory.'/.env');
        $this->assertSame('preserve existing content', File::get($database));
    }

    public function test_default_seed_only_inserts_missing_reference_plans(): void
    {
        $plan = SubscriptionPlan::factory()->create(['slug' => 'standard', 'name' => 'Configured plan', 'is_active' => false]);
        $configuredValues = $plan->fresh()->getAttributes();

        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('subscription_plans', 3);
        $this->assertSame($configuredValues, $plan->fresh()->getAttributes());
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('tenants');
    }

    public function test_demo_seeding_is_rejected_in_preproduction_even_when_forced(): void
    {
        $this->app->instance('env', 'preproduction');

        try {
            Artisan::call('db:seed', ['--class' => DemoShopSeeder::class, '--force' => true]);
            $this->fail('The demo seeder must reject a preproduction environment.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('restricted to local and testing', $exception->getMessage());
        }

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('tenants');
    }

    public function test_demo_seeding_rejects_a_preproduction_config_with_a_local_console_environment(): void
    {
        $this->app->instance('env', 'local');
        config(['app.env' => 'preproduction']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('restricted to local and testing');

        Artisan::call('db:seed', ['--class' => DemoShopSeeder::class, '--force' => true]);
    }

    public function test_explicit_demo_seeding_preserves_an_existing_database_on_repeat(): void
    {
        $this->seed(DemoShopSeeder::class);
        $this->assertDatabaseCount('tenants', 2);
        $this->assertDatabaseHas('users', ['username' => 'abdi', 'is_platform_admin' => false]);

        try {
            Artisan::call('db:seed', ['--class' => DemoShopSeeder::class]);
            $this->fail('The demo seeder must reject a database already containing a shop.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('requires a fresh disposable database', $exception->getMessage());
        }

        $this->assertDatabaseCount('tenants', 2);
    }
}
