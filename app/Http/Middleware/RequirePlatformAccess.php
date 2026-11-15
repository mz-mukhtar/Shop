<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize('platform.tenants.manage');

        return $next($request);
    }
}
