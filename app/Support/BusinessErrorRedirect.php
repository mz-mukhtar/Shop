<?php

namespace App\Support;

use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BusinessErrorRedirect
{
    public function __construct(private TenantContext $context, private Capabilities $access) {}

    public function render(Request $request, HttpException $exception): ?Response
    {
        if (! in_array($exception->getStatusCode(), [409, 429], true) || $request->expectsJson()
            || $request->is('api/*') || ! $request->routeIs('shop.*', 'platform.*')) {
            return null;
        }
        $actor = $request->user() ? User::query()->find($request->user()->getAuthIdentifier()) : null;
        if (! $actor || ! $actor->is_active || ! $actor->hasVerifiedEmail()
            || (int) $request->session()->get('auth_version', -1) !== $actor->session_version) {
            return app(ExceptionHandler::class)->render($request, new AccessDeniedHttpException);
        }
        if ($request->routeIs('platform.*')) {
            $destination = $this->platformDestination($request, $actor);
        } else {
            $target = $this->shopTarget($request);
            if ($target === null) {
                return null;
            }
            try {
                $destination = $this->context->runForUser($actor, fn (): ?string => $this->shopDestination($request, $actor, $target));
            } catch (HttpException $denied) {
                if ($denied->getStatusCode() !== 403) {
                    throw $denied;
                }
                $destination = route('account.show');
            }
        }
        if ($destination === null) {
            return null;
        }
        $message = $exception->getStatusCode() === 429 ? 'authui.throttled' : $exception->getMessage();
        if (! str_starts_with($message, 'inventory.') && ! str_starts_with($message, 'catalogui.')
            && ! str_starts_with($message, 'adminui.') && $message !== 'authui.throttled') {
            $message = 'adminui.conflict';
        }
        $headers = [];
        foreach ($exception->getHeaders() as $name => $value) {
            if (in_array(strtolower($name), ['retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset'], true)) {
                $headers[$name] = $value;
            }
        }
        $status = $request->header('X-Inertia') && ! $request->isMethod('GET') ? 303 : 302;
        $response = redirect($destination, $status, $headers)->withErrors(['operation' => $message]);
        $retry = $response->headers->get('Retry-After');
        $request->session()->forget('status');
        $response->with('operationRetryAfter', $retry !== null && ctype_digit($retry) ? $retry : null);

        return $response;
    }

    /** @return array{string, list<string>, string|null, class-string<Model>|null}|null */
    private function shopTarget(Request $request): ?array
    {
        return match ($request->route()->getName()) {
            'shop.products.publication', 'shop.products.update', 'shop.products.image.store', 'shop.products.image.delete' => ['shop.products.show', ['catalog.view'], 'product', Product::class],
            'shop.receipts.store' => ['shop.receipts.create', ['inventory.receive', 'costs.view'], null, null],
            'shop.receipts.post', 'shop.receipts.update', 'shop.receipts.cancel', 'shop.receipts.edit' => ['shop.receipts.show', ['inventory.view', 'costs.view'], 'receipt', InventoryReceipt::class],
            'shop.receipts.create', 'shop.receipts.show' => ['shop.receipts.index', ['inventory.view', 'costs.view'], null, null],
            'shop.counts.submit', 'shop.counts.review' => ['shop.counts.show', ['inventory.adjust.propose'], 'count', StockCount::class],
            'shop.counts.store', 'shop.counts.show' => ['shop.counts.index', ['inventory.adjust.propose'], null, null],
            'shop.receipts.index', 'shop.counts.index', 'shop.inventory.show', 'shop.movements.index' => ['shop.inventory.index', ['inventory.view'], null, null],
            'shop.inventory.index' => ['shop.home', ['shop.view'], null, null],
            'shop.staff.store', 'shop.staff.update', 'shop.staff.invitation' => ['shop.staff.index', ['staff.view'], null, null],
            'shop.staff.index' => ['shop.home', ['shop.view'], null, null],
            'shop.settings.update' => ['shop.settings', ['shop.settings.update'], null, null],
            default => $this->existingShopTarget($request),
        };
    }

    /** @return array{string, list<string>, null, null}|null */
    private function existingShopTarget(Request $request): ?array
    {
        foreach (['products' => 'catalog.view', 'categories' => 'catalog.view', 'suppliers' => 'suppliers.view', 'imports' => 'catalog.import'] as $area => $capability) {
            if ($request->routeIs('shop.'.$area.'.*')) {
                return $request->routeIs('shop.'.$area.'.index')
                    ? ['shop.home', ['shop.view'], null, null]
                    : ['shop.'.$area.'.index', [$capability], null, null];
            }
        }

        return null;
    }

    /** @param array{string, list<string>, string|null, class-string<Model>|null} $target */
    private function shopDestination(Request $request, User $actor, array $target): ?string
    {
        [$name, $capabilities, $parameter, $model] = $target;
        foreach ($capabilities as $capability) {
            if (! $this->access->allows($actor, $capability)) {
                return route('account.show');
            }
        }
        if ($parameter === null) {
            return route($name);
        }
        // Throttling can precede binding. Requery even a bound model under the authorized tenant.
        $value = $request->route($parameter);
        $id = $value instanceof Model ? $value->getKey() : $value;
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        $resource = $model::query()->find($id);

        return $resource ? route($name, [$parameter => $resource->getKey()]) : null;
    }

    private function platformDestination(Request $request, User $actor): ?string
    {
        if (! $this->access->platform($actor)) {
            return null;
        }
        if ($request->routeIs('platform.shops.store')) {
            return route('platform.shops.create');
        }
        if (! $request->routeIs('platform.shops.status', 'platform.shops.plan', 'platform.shops.invitation')) {
            return null;
        }
        $value = $request->route('tenant');
        $id = $value instanceof Tenant ? $value->getKey() : $value;
        $tenant = is_scalar($id) && ctype_digit((string) $id) ? Tenant::query()->find($id) : null;

        return $tenant ? route('platform.shops.show', $tenant) : null;
    }
}
