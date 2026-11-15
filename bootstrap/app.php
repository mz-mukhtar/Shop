<?php

use App\Http\Middleware\AccountSession;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequirePlatformAccess;
use App\Http\Middleware\ResetTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ResetTenantContext::class);
        $middleware->redirectUsersTo(fn (Request $request): string => route($request->user()->hasVerifiedEmail() ? 'account.show' : 'verification.notice'));
        $middleware->alias(['tenant' => ResolveTenantContext::class, 'platform' => RequirePlatformAccess::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, AccountSession::class);
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveTenantContext::class,
        );
        $middleware->prependToPriorityList(ResolveTenantContext::class, EnsureEmailIsVerified::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequirePlatformAccess::class);
        $middleware->web(append: [
            AccountSession::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpException $exception, Request $request): ?RedirectResponse {
            if (in_array($exception->getStatusCode(), [409, 429], true) && ! $request->expectsJson() && $request->routeIs('platform.*', 'shop.*')) {
                $route = $request->routeIs('platform.*') ? ($request->route('tenant') ? route('platform.shops.show', $request->route('tenant')) : route('platform.shops.create')) : ($request->routeIs('shop.settings.*') ? route('shop.settings') : route('shop.staff.index'));

                foreach (['products', 'categories', 'suppliers', 'imports'] as $area) {
                    if ($request->routeIs('shop.'.$area.'.*')) {
                        $route = route('shop.'.$area.'.index');
                    }
                }

                return redirect($route)->withErrors(['operation' => $exception->getStatusCode() === 429 ? 'authui.throttled' : ((str_starts_with($exception->getMessage(), 'adminui.') || str_starts_with($exception->getMessage(), 'catalogui.')) ? $exception->getMessage() : 'adminui.conflict')]);
            }
            if ($exception->getStatusCode() === 429 && ! $request->expectsJson()
                && $request->is('login', 'forgot-password', 'reset-password', 'invitation', 'account/verification-code', 'account/verify-email')) {
                return redirect()->route(match ($request->path()) {
                    'login' => 'login', 'forgot-password' => 'password.request', 'reset-password' => 'password.reset', 'invitation' => 'invitation.show',
                    default => 'verification.notice',
                })->withErrors(['email' => 'authui.throttled', 'code' => 'authui.throttled']);
            }

            return null;
        });
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'code', 'token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
