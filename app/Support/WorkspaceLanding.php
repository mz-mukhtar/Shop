<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class WorkspaceLanding
{
    public function redirect(Request $request): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $platform = Gate::allows('platform.tenants.manage');
        $shop = ! $platform && $actor->tenant?->status === 'active' && app(TenantContext::class)->runForUser($actor, fn (): bool => Gate::allows('shop.view'));
        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && str_starts_with($intended, $request->getSchemeAndHttpHost().'/')) {
            try {
                $target = Route::getRoutes()->match(Request::create($intended, 'GET'));
                if ($target->named('account.show') || ($platform && $target->named('platform.*')) || ($shop && $target->named('shop.*'))) {
                    return redirect()->to($intended);
                }
            } catch (HttpExceptionInterface) {
                // An old bookmark can refer to a route removed in a newer release.
            }
        }

        return redirect()->route($platform ? 'platform.overview' : ($shop ? 'shop.home' : 'account.show'));
    }
}
