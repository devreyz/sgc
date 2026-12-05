<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AssociatePortalAccess
{
    public function handle(Request $request, Closure $next, string $role = 'associado')
    {
        if ($user = Auth::guard('web')->user()) {
            abort_unless($user->status, 403);

            return app(TenantFromSlugMiddleware::class)->handle($request, function (Request $request) use ($next, $role) {
                return $role === 'membership' ? $next($request) : app(CheckUserRole::class)->handle($request, $next, $role);
            });
        }

        if (! $request->cookie(\App\Services\MemberCardIdentity::COOKIE)) {
            return $request->expectsJson() ? response()->json(['message' => 'Sessão encerrada.'], 401) : redirect()->guest(route('login'));
        }

        return app(MemberCardContext::class)->handle($request, function (Request $request) use ($next) {
            $credential = $request->attributes->get('member_identity')->credential;
            $routeTenant = $request->route('tenant');
            $slug = is_string($routeTenant) ? $routeTenant : $routeTenant?->slug;
            abort_unless($slug === $credential->tenant->slug, 403);
            $request->route()->setParameter('tenant', $credential->tenant);
            $request->attributes->set('member_associate', $credential->associate);

            return $next($request);
        });
    }
}
