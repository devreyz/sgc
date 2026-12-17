<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;

final class DotScope
{
    public function handle(Request $request, Closure $next)
    {
        $tenant = $request->route('tenant');
        $slug = $tenant instanceof Tenant ? $tenant->slug : $tenant;
        abort_unless($request->session()->get('tenant_id') &&
            Tenant::whereKey($request->session()->get('tenant_id'))->where('active', true)->where('slug', $slug)->exists(),
            403, 'Organização alterada. Reabra o portal.');

        return $next($request);
    }
}
