<?php

use App\Http\Middleware\AccountSession;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequirePlatformAccess;
use App\Http\Middleware\ResetTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use App\Support\BusinessErrorRedirect;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

$application = Application::configure(basePath: dirname(__DIR__))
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
        $exceptions->render(function (ValidationException $exception, Request $request): void {
            // Private pages suppress the referrer. A previous full-page visit may be the login screen.
            $product = $request->route('product');
            $destination = match ($request->route()?->getName()) {
                'shop.receipts.store' => route('shop.receipts.create'),
                'shop.receipts.update' => route('shop.receipts.edit', $request->route('receipt')),
                'shop.receipts.post', 'shop.receipts.cancel' => route('shop.receipts.show', $request->route('receipt')),
                'shop.products.store' => route('shop.products.create'),
                'shop.products.update' => route('shop.products.edit', $product),
                'shop.products.image.store', 'shop.products.image.delete' => route('shop.products.show', $product),
                'shop.products.publication' => route('shop.products.preview', $product),
                default => null,
            };
            if ($destination !== null) {
                $exception->redirectTo($destination);
            }
        });
        $exceptions->render(function (HttpException $exception, Request $request): ?Response {
            if ($response = app(BusinessErrorRedirect::class)->render($request, $exception)) {
                return $response;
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

$application->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
    $settings = $app->basePath('.shop-settings.json');
    if (is_file($settings)) {
        $app['config']->set(json_decode(file_get_contents($settings), true, flags: JSON_THROW_ON_ERROR));
    }
});

return $application;
