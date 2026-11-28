<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.asset_url' => 'https://assets.example.test']);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    protected function withinTenant(Tenant $tenant, \Closure $callback): mixed
    {
        return $this->app->make(TenantContext::class)->runForTenant($tenant, $callback);
    }
}
