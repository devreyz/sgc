<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MemberCardCredential;
use App\Models\MemberCardSession;
use App\Models\ProductionDelivery;
use App\Policies\MemberCardReadPolicy;
use App\Services\AssociateFinancialSummaryService;
use App\Services\AssociateServiceHistory;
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
    public function compact(string $compact)
    {
        $bytes = base64_decode(strtr($compact, '-_', '+/').'=', true);
        abort_unless($bytes !== false && strlen($bytes) === 32 && CampoDot::compact(bin2hex($bytes)) === $compact, 404);

        return redirect()->route('member-card.access', ['identifier' => bin2hex($bytes)])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow, noarchive']);
    }

    public function show(Request $request, ?string $identifier = null)
    {
        $credential = $identifier ? MemberCardCredential::with(['tenant', 'associate'])->where('identifier', $identifier)->whereNull('revoked_at')->first() : null;
        $valid = $credential && $credential->tenant?->active && $credential->associate
            && (int) $credential->associate->tenant_id === (int) $credential->tenant_id;
        $name = null;
        $number = null;
        if ($valid) {
            $parts = preg_split('/\s+/u', trim($credential->associate->display_name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $name = count($parts) > 1 ? $parts[0].' '.Str::substr((string) end($parts), 0, 1).'.' : Str::substr($parts[0] ?? 'Associado', 0, 1).'.';
            $membershipNumber = MemberCardPdf::membershipNumber($credential->associate);
            $number = Str::mask($membershipNumber, '•', 0, max(1, mb_strlen($membershipNumber) - 4));
        }

        $data = [
            'identifier' => $identifier, 'validCard' => (bool) $valid,
            'organizationName' => $valid ? $credential->tenant->name : null,
            'memberDisplayName' => $name, 'memberCode' => $number,
            'optical' => $valid && CampoDot::isOpticalHash($credential->code_hash),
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
        $old = app(MemberCardIdentity::class)->resolve($request);
        if ($old) {
            $old->update(['revoked_at' => now()]);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('member-card.portal')->withCookie(Cookie::make(MemberCardIdentity::COOKIE, $token, 480, '/', null,
            $request->isSecure() || app()->isProduction(), true, false, 'lax'));
    }

    public function portal(Request $request, AssociateFinancialSummaryService $financial, AssociateServiceHistory $history, MemberCardReadPolicy $policy)
    {
        $identity = $request->attributes->get('member_identity');
        $section = $request->query('section', 'overview');
        abort_unless($identity instanceof MemberCardSession && is_string($section) && $policy->allows($identity, $section), 403);
        $associate = $identity->credential->associate;
        $tenant = $identity->credential->tenant;
        $contributions = app(AssociativeContributions::class);
        $items = match ($section) {
            'deliveries' => ProductionDelivery::forTenant($tenant->id)->where('associate_id', $associate->id)->whereNull('parent_delivery_id')->with('product')->orderByDesc('delivery_date')->simplePaginate(15),
            'services' => $history->paginate($associate),
            'payments' => $financial->payments($tenant->id, $associate->id, null, 50),
            'receipts' => $financial->receipts($tenant->id, $associate->id, null, 50),
            'contributions' => $contributions->memberCharges($tenant->id, $associate->id)->paginate(15),
            'history' => $associate->ledgerEntries()->where('tenant_id', $tenant->id)->latest('transaction_date')->simplePaginate(15),
            default => collect(),
        };
        $showContributions = $policy->allows($identity, 'contributions');

        return response()->view('associate.card-access', [
            'member' => $policy->card($identity), 'organizationName' => $tenant->name, 'section' => $section, 'items' => $items,
            'showContributions' => $showContributions,
            'contributionDue' => $section === 'overview' && $showContributions ? $contributions->upcomingForMember($tenant->id, $associate->id) : collect(),
            'summary' => $section === 'overview' ? $financial->summary($tenant->id, $associate->id) : [],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request)
    {
        $identity = $request->attributes->get('member_identity');
        $identity->update(['revoked_at' => now()]);
        app(SecurityAuditService::class)->record('member_card.logout', 'success', [
            'tenant_id' => $identity->credential->tenant_id, 'associate_id' => $identity->credential->associate_id,
        ]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('member-card.access')->withoutCookie(MemberCardIdentity::COOKIE)
            ->header('Clear-Site-Data','"cache", "storage"')->header('Cache-Control','no-store, private');
    }
}
