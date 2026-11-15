<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config([
            'inertia.devtools.except' => [...config('inertia.devtools.except', []), 'otp/*', 'account*', 'platform/*', 'shop*', 'invitation', 'login', 'logout', 'forgot-password', 'reset-password'],
            'inertia.devtools.redact.keys' => [...config('inertia.devtools.redact.keys', []), 'code', 'token', 'password', 'password_confirmation'],
        ]);
        foreach (array_keys(Capabilities::ROLES) as $capability) {
            Gate::define($capability, fn (User $user, ?Model $resource = null): bool => app(Capabilities::class)->allows($user, $capability, $resource));
        }
        Route::bind('staff', fn (string $id) => User::query()->where('tenant_id', app(TenantContext::class)->requireId())->whereKey($id)->firstOrFail());
        foreach (['product' => Product::class, 'category' => Category::class, 'supplier' => Supplier::class] as $parameter => $model) {
            Route::bind($parameter, fn (string $id) => $model::query()->whereKey($id)->firstOrFail());
        }
        RateLimiter::for('administration.write', fn (Request $request): array => [Limit::perMinute(20)->by('actor:'.$request->user()?->id), Limit::perMinute(60)->by('ip:'.$request->ip())]);
        RateLimiter::for('account.login', fn (Request $request): Limit => Limit::perMinute(25)->by($request->ip()));
        RateLimiter::for('account.recovery', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('account.reset', fn (Request $request): Limit => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('otp.send', fn (Request $request): Limit => Limit::perMinutes(10, max(1, (int) config('ethionext.otp.send_per_ip_per_ten_minutes')))->by($request->ip()));
        RateLimiter::for('otp.verify', fn (Request $request): Limit => Limit::perMinutes(10, max(1, (int) config('ethionext.otp.verify_per_ip_per_ten_minutes')))->by($request->ip()));
    }
}
