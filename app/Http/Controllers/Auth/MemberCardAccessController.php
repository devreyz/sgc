<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MemberCardCredential;
use App\Services\AssociativeContributions;
use App\Services\MemberCardAccess;
use App\Services\MemberCardIdentity;
use App\Services\MemberCardPdf;
use App\Services\SecurityAuditService;
use App\Support\CampoDot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

final class MemberCardAccessController extends Controller
{
    public function compact(Request $request, string $compact)
    {
        $bytes = base64_decode(strtr($compact, '-_', '+/').'=', true);
        abort_unless($bytes !== false && strlen($bytes) === 32 && CampoDot::compact(bin2hex($bytes)) === $compact, 404);

        $scan = $request->boolean('scan');
        return redirect()->route($scan ? 'member-card.scan' : 'member-card.access',
            ['identifier' => bin2hex($bytes)] + ($scan ? ['start' => 1] : []))
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow, noarchive']);
    }

    public function show(Request $request, ?string $identifier = null)
    {
        if ($identity = app(MemberCardIdentity::class)->resolve($request)) {
            return redirect()->route('associate.dashboard', ['tenant' => $identity->credential->tenant->slug]);
        }

        $credential = $identifier ? MemberCardCredential::with(['tenant', 'associate'])->where('identifier', $identifier)->whereNull('revoked_at')->first() : null;
        $valid = $credential && $credential->tenant?->active && $credential->associate
            && (int) $credential->associate->tenant_id === (int) $credential->tenant_id;
        $name = null;
        $number = null;
        $pendingMonthly = null;
        if ($valid) {
            $parts = preg_split('/\s+/u', trim($credential->associate->display_name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $name = count($parts) > 1 ? $parts[0].' '.Str::substr((string) end($parts), 0, 1).'.' : Str::substr($parts[0] ?? 'Associado', 0, 1).'.';
            $membershipNumber = MemberCardPdf::membershipNumber($credential->associate);
            $number = Str::mask($membershipNumber, '•', 0, max(1, mb_strlen($membershipNumber) - 4));
            $monthlyStatus = app(AssociativeContributions::class)->monthlyStatusForMember($credential->tenant_id, $credential->associate_id);
            $pendingMonthly = $monthlyStatus['pending'] ?? null;
        }

        $data = [
            'identifier' => $identifier, 'validCard' => (bool) $valid,
            'organizationName' => $valid ? $credential->tenant->name : null,
            'memberDisplayName' => $name, 'memberCode' => $number,
            'optical' => $valid && CampoDot::isOpticalHash($credential->code_hash),
            'pendingMonthly' => $pendingMonthly,
        ];
        $scanner = ! $identifier || $request->routeIs('member-card.scan');
        $view = $scanner ? 'auth.member-card' : 'auth.login';
        $viewData = $scanner
            ? $data + ['urlHash' => $data['optical'] ? CampoDot::urlHash($identifier) : null]
            : ['cardDetails' => $data];

        return response()->view($view, $viewData, $identifier && ! $valid ? 404 : 200)
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow, noarchive']);
    }

    public function login(Request $request, MemberCardAccess $access)
    {
        $identifier = $request->post('identifier');
        $code = $request->post('code');
        $urlHash = $request->post('url_hash');
        $fail = fn () => (is_string($identifier) && preg_match('/\A[a-f0-9]{64}\z/', $identifier)
            ? redirect()->route('member-card.scan', ['identifier' => $identifier])
            : redirect()->route('member-card.access'))
            ->withErrors(['access' => 'Não foi possível acessar. Confira a carteirinha e tente mais tarde.']);
        // No raw credentials in flashed old input; optical login cannot use the legacy hash branch.
        if (! is_string($identifier) || ! preg_match('/\A[a-f0-9]{64}\z/', $identifier) || ! is_string($code)
            || (! CampoDot::valid($code) && ! preg_match('/\A[0-9]{8}\z/', $code)) || ($urlHash !== null && ! is_string($urlHash))) {
            return $fail();
        }
        $token = $access->authenticate($request, $identifier, $code, $urlHash);
        if (! $token) {
            return $fail();
        }
        // Retire any earlier card session on this browser, without authenticating a User.
        $sessions = app(MemberCardIdentity::class);
        $identity = $sessions->resolveToken($token);
        abort_unless($identity, 403);
        $old = $sessions->resolve($request);
        if ($old) {
            $old->update(['revoked_at' => now()]);
        }
        if ($userId = Auth::guard('web')->id()) {
            app(\App\Services\PushSubscriptionSessionService::class)->revokeCurrentSession($userId, $request->session());
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $minutes = max(1, (int) ceil((now()->diffInSeconds($identity->expires_at)) / 60));
        return redirect()->route('associate.dashboard', ['tenant' => $identity->credential->tenant->slug])->withCookie(Cookie::make(MemberCardIdentity::COOKIE, $token, $minutes, '/', null,
            $request->isSecure() || app()->isProduction(), true, false, 'lax'));
    }

    public function portal(Request $request)
    {
        return redirect()->route('associate.dashboard', [
            'tenant' => $request->attributes->get('member_identity')->credential->tenant->slug,
        ]);
    }

    public function confirmOwnCard(Request $request)
    {
        $credential = $request->attributes->get('member_identity')->credential;
        $account = $credential->associate->user;
        abort_unless($account?->status && $account->belongsToTenant($credential->tenant_id), 403);
        $request->session()->put('identity.card_target', ['user' => $account->id, 'tenant' => $credential->tenant->slug]);

        return redirect()->route('login', ['account' => 1]);
    }

    public function logout(Request $request, MemberCardIdentity $sessions)
    {
        if ($identity = $sessions->resolve($request)) {
            $identity->update(['revoked_at' => now()]);
            app(SecurityAuditService::class)->record('member_card.logout', 'success', [
                'tenant_id' => $identity->credential->tenant_id, 'associate_id' => $identity->credential->associate_id,
            ]);
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $response = $request->expectsJson()
            ? response()->json(['redirect' => route('login', absolute: false)])
            : redirect()->route('login', status: 303);

        return $response->withoutCookie(MemberCardIdentity::COOKIE)
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
