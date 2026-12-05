<?php

namespace App\Http\Middleware;

use App\Services\IdentityConfirmation;
use Closure;
use Illuminate\Http\Request;

final class ConfirmAppIdentity
{
    public function handle(Request $request, Closure $next, string $mode = 'app')
    {
        $user = $request->user();
        if (! $user || $request->routeIs('identity.*', 'auth.*', 'login', 'logout', 'security.index', 'security.reauth.*', 'app.portal')) {
            return $next($request);
        }

        if ($mode !== 'recent' && (
            (! $request->session()->get('identity.app') && ! str_contains((string) $request->userAgent(), 'SGCAndroid/'))
            || ! IdentityConfirmation::isAdministrator($user)
        )) {
            return $next($request);
        }

        $activity = (int) $request->session()->get('identity.confirmation.activity', 0);
        $fresh = $mode === 'recent'
            ? IdentityConfirmation::fresh($request, (int) config('security.recent_auth_seconds', 600))
            : IdentityConfirmation::fresh($request, 12 * 3600) && $activity >= now()->timestamp - 15 * 60;

        if (! $fresh) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                $request->session()->put('identity.return', $request->getRequestUri());

                return redirect()->route('identity.confirm');
            }

            return response()->json(['message' => 'Confirme sua identidade para continuar.', 'reauth_url' => route('identity.confirm')], 423)
                ->header('X-SGC-Identity-Required', $mode === 'app' ? 'app' : 'recent');
        }

        if ($mode === 'app' && (! $request->isMethodSafe() || ! $request->expectsJson())) {
            $request->session()->put('identity.confirmation.activity', now()->timestamp);
        }

        return $next($request);
    }
}
