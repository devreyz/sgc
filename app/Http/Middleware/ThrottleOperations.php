<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

final class ThrottleOperations extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        $route = $request->route();
        $operation = $route->getName() ?? $route->uri();
        $tenant = $route->originalParameter('tenant');
        $limit = (int) $maxAttempts;

        if ($request->user()) {
            $limit = max(90, $limit);
        }

        // Laravel adds the user or IP to this prefix and handles the 429 headers.
        $key = 'operations:'.hash('sha256', serialize([$operation, $tenant, $prefix])).':';

        return parent::handle($request, $next, $limit, $decayMinutes, $key);
    }
}
