<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user(), 401);

        return $this->context->runForUser($request->user(), function () use ($request, $next): Response {
            $requested = $request->route('tenant');
            $requested = $requested instanceof Tenant ? $requested->getKey() : $requested;
            foreach ([$requested, $request->input('tenant_id'), $request->header('X-Tenant-ID')] as $tenantId) {
                abort_if($tenantId !== null && ! is_int($tenantId) && ! is_string($tenantId), 403);
                abort_if($tenantId !== null && (string) $tenantId !== (string) $this->context->requireId(), 403);
            }

            return $next($request);
        });
    }
}
