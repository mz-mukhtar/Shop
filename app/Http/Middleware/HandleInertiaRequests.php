<?php

namespace App\Http\Middleware;

use App\Services\CustomerReturns;
use App\Services\RetailLedger;
use App\Support\Capabilities;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->routeIs('home', 'directory.*')) {
            Inertia::flushShared();
        }
        if ($request->routeIs('directory.*')) {
            return [];
        }
        if ($request->routeIs('home')) {
            return [
                'account' => $request->user() ? ['verified' => $request->user()->hasVerifiedEmail()] : null,
                'accountRoutes' => ['login' => route('login'), 'account' => route('account.show'), 'verification' => route('verification.notice')],
            ];
        }
        if ($request->is('platform', 'shop', 'shop/*', 'platform/*')) {
            Inertia::encryptHistory();
        }

        return [
            ...parent::share($request),
            'navigation' => function () use ($request): array {
                $user = $request->user();
                $links = [];
                if (! $user || ! $user->hasVerifiedEmail()) {
                    return $links;
                }
                $access = app(Capabilities::class);
                if ($access->platform($user)) {
                    $links[] = ['label' => 'adminui.platform', 'url' => route('platform.shops.index')];
                }
                $tenant = $user->tenant;
                if (! $request->routeIs('account.show') && $tenant && $tenant->status === 'active' && $user->role !== 'super_admin') {
                    $links = [...$links, ...app(TenantContext::class)->runForUser($user, function () use ($user, $access): array {
                        $navigation = [];
                        foreach (['shop.view' => ['adminui.portal', 'shop.home'], 'catalog.view' => ['catalogui.products', 'shop.products.index'], 'suppliers.view' => ['catalogui.suppliers', 'shop.suppliers.index'], 'inventory.view' => ['inventory.title', 'shop.inventory.index'], 'staff.view' => ['adminui.staff', 'shop.staff.index'], 'shop.settings.update' => ['adminui.settings', 'shop.settings']] as $capability => [$label, $route]) {
                            if ($access->allows($user, $capability)) {
                                $navigation[] = ['label' => $label, 'url' => route($route)];
                                if ($capability === 'catalog.view') {
                                    $navigation[] = ['label' => 'catalogui.categories', 'url' => route('shop.categories.index')];
                                }
                            }
                        }

                        $ledger = app(RetailLedger::class);
                        $own = $ledger->scope($user);
                        if ($access->allows($user, 'sales.view', $own) || $access->allows($user, 'cash.session.open_close', $own, true)) {
                            $navigation[] = ['label' => 'retail.sales', 'url' => route('shop.sales.index')];
                        }

                        $returns = app(CustomerReturns::class);
                        if ($returns->eligible($user, 'one') || $returns->eligible($user, 'two')) {
                            $navigation[] = ['label' => 'retail.returns', 'url' => route('shop.returns.index')];
                        }

                        foreach (['customers.view' => 'customers', 'expenses.view' => 'expenses'] as $cap => $page) {
                            if ($access->allows($user, $cap)) {
                                $navigation[] = ['label' => 'retail.'.$page, 'url' => route('shop.'.$page.'.index')];
                            }
                        }
                        if ($access->allows($user, 'reports.sales') || $access->allows($user, 'reports.inventory') || $access->allows($user, 'reports.financial')) {
                            $navigation[] = ['label' => 'retail.reports', 'url' => route('shop.reports.index')];
                        }

                        return $navigation;
                    })];
                }

                return $links;
            },
            'account' => fn (): ?array => $request->user() ? [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'verified' => $request->user()->hasVerifiedEmail(),
            ] : null,
            'workspace' => fn (): ?array => $request->routeIs('shop.*') && $request->user()?->tenant ? ['name' => $request->user()->tenant->name] : null,
            'timeZone' => config('app.timezone'),
            'status' => fn (): ?string => $request->session()->get('status'),
            'operationRetryAfter' => fn (): ?string => $request->session()->get('operationRetryAfter'),
            'accountRoutes' => [
                'home' => route('home'), 'login' => route('login'), 'logout' => route('logout'),
                'forgot' => route('password.request'), 'reset' => route('password.reset'),
                'account' => route('account.show'), 'invitation' => route('invitation.show'), 'verification' => route('verification.notice'),
                'sendCode' => route('verification.send'), 'verifyCode' => route('verification.verify'),
            ],
        ];
    }
}
