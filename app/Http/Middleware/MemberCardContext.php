<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class MemberCardContext
{
    public function handle(Request $request, Closure $next)
    {
        Auth::guard('member')->forgetUser();
        $identity = Auth::guard('member')->user();
        if (! $identity) {
            return $request->expectsJson()
                ? response()->json(['message' => 'A sessão da carteirinha expirou.'], 401)
                : redirect()->route('member-card.access');
        }
        $credential = $identity->credential;
        // The web guard remains untouched. This principal is never a User.
        $request->attributes->set('member_identity', $identity);
        session(['tenant_id' => $credential->tenant_id, 'tenant_slug' => $credential->tenant->slug]);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        return $response;
    }
}
