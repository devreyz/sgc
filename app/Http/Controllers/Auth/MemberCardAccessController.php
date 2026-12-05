<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\MemberCardCredential;
use App\Models\ProductionDelivery;
use App\Services\AssociateFinancialSummaryService;
use App\Services\AssociateServiceHistory;
use App\Services\MemberCardAccess;
use App\Services\MemberCardIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

final class MemberCardAccessController extends Controller
{
    public function compact(string $compact)
    {
        $bytes = base64_decode(strtr($compact, '-_', '+/').'=', true);
        abort_unless($bytes !== false && strlen($bytes) === 32 && rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') === $compact, 404);

        return redirect()->route('member-card.access', ['identifier' => bin2hex($bytes)])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function show(Request $request, ?string $identifier = null)
    {
        $credential = $identifier ? MemberCardCredential::with('tenant')->where('identifier', $identifier)->whereNull('revoked_at')->first() : null;
        return response()->view('auth.member-card', ['identifier' => $identifier, 'organization' => $credential?->tenant?->active ? $credential->tenant : null])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function login(Request $request, MemberCardAccess $access)
    {
        // Never flash either component of the physical credential to session storage.
        $identifier = $request->input('identifier');
        $code = $request->input('code');
        if (! is_string($identifier) || ! is_string($code)
            || ! preg_match('/\A[a-f0-9]{64}\z/', $identifier) || ! preg_match('/\A[0-9]{8}\z/', $code)) {
            return back()->withErrors(['access' => 'Não foi possível acessar. Confira a carteirinha e tente mais tarde.']);
        }
        $token = $access->authenticate($request, $identifier, $code);
        if (! $token) return back()->withErrors(['access' => 'Não foi possível acessar. Confira a carteirinha e tente mais tarde.']);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('member-card.portal')->withCookie(Cookie::make(MemberCardIdentity::COOKIE, $token, 43200, '/', null,
            $request->isSecure() || app()->isProduction(), true, false, 'lax'));
    }

    public function portal(Request $request, AssociateFinancialSummaryService $financial, AssociateServiceHistory $history)
    {
        $identity = $request->attributes->get('member_identity');
        $associate = $identity->credential->associate;
        $tenant = $identity->credential->tenant;
        $section = $request->query('section', 'overview');
        abort_unless(in_array($section, ['overview', 'deliveries', 'services', 'payments', 'receipts', 'history', 'card', 'contributions'], true), 404);
        $items = match ($section) {
            'deliveries' => ProductionDelivery::forTenant($tenant->id)->where('associate_id', $associate->id)->whereNull('parent_delivery_id')
                ->with('product')->orderByDesc('delivery_date')->simplePaginate(15),
            'services' => $history->paginate($associate),
            'payments' => $financial->payments($tenant->id, $associate->id, null, 50),
            'receipts' => $financial->receipts($tenant->id, $associate->id, null, 50),
            'contributions' => app(\App\Services\AssociativeContributions::class)->memberCharges($tenant->id, $associate->id)->paginate(15),
            'history' => $associate->ledgerEntries()->where('tenant_id', $tenant->id)->latest('transaction_date')->simplePaginate(15),
            default => collect(),
        };
        return view('associate.card-access', compact('associate', 'tenant', 'section', 'items') + [
            'contributionDue' => $section === 'overview' ? app(\App\Services\AssociativeContributions::class)->upcomingForMember($tenant->id, $associate->id) : collect(),
            'summary' => $section === 'overview' ? $financial->summary($tenant->id, $associate->id) : [],
        ]);
    }

    public function logout(Request $request)
    {
        $identity = $request->attributes->get('member_identity');
        $identity->update(['revoked_at' => now()]);
        app(\App\Services\SecurityAuditService::class)->record('member_card.logout', 'success', [
            'tenant_id' => $identity->credential->tenant_id, 'associate_id' => $identity->credential->associate_id,
        ]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('member-card.access')->withoutCookie(MemberCardIdentity::COOKIE)
            ->header('Clear-Site-Data', '"cache", "storage"')->header('Cache-Control', 'no-store, private');
    }
}
