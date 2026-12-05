<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\Tenant;
use App\Services\MemberCardAccess;
use App\Services\MemberCardPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    /**
     * Show the digital wallet page.
     */
    public function show(Request $request)
    {
        $user = Auth::user();

        // Get current tenant from route or session
        $tenant = null;
        if ($request->route('tenant')) {
            $routeTenant = $request->route('tenant');
            $tenant = is_string($routeTenant)
                ? Tenant::where('slug', $routeTenant)->first()
                : $routeTenant;
        } elseif (session('tenant_id')) {
            $tenant = Tenant::find(session('tenant_id'));
        }

        if (! $tenant) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        // Check if user is a member of this tenant
        if (! $tenant->active || ! $user->status || ! $user->belongsToTenant($tenant->id)) {
            return redirect()->route('home')->with('error', 'Você não tem acesso a esta organização.');
        }

        // Get user's relation with tenant
        $tenantUser = DB::table('tenant_user')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        // Get associate data if user is an associate
        $associate = Associate::where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->first();

        // Get membership card data
        $membershipCard = [
            'member_since' => $associate?->admission_date ?? $associate?->created_at ?? $tenantUser?->created_at,
            'member_number' => $associate ? MemberCardPdf::membershipNumber($associate) : null,
        ];

        return response()->view('wallet.show', [
            'user' => $user,
            'tenant' => $tenant,
            'associate' => $associate,
            'memberDisplayName' => $associate?->display_name ?? $user->getTenantName($tenant->id),
            'membershipCard' => $membershipCard,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Generate printable membership card.
     */
    public function printCard(Request $request, MemberCardPdf $cards)
    {
        $user = Auth::user();

        $tenant = null;
        if ($request->route('tenant')) {
            $routeTenant = $request->route('tenant');
            $tenant = is_string($routeTenant)
                ? Tenant::where('slug', $routeTenant)->first()
                : $routeTenant;
        }

        abort_unless($tenant?->active && $user->status && $user->belongsToTenant($tenant->id), 403);

        // Check if user is an associate
        $associate = Associate::where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();

        $year = $request->validate(['year' => 'sometimes|integer|between:2000,2099'])['year'] ?? null;
        return response($cards->render($tenant, $associate, $user, $request->boolean('cut_marks', true), null, null, $year ? (int) $year : null), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="carteirinha-sgc.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Origin' => 'generated',
            'X-SGC-Document-Title' => 'Carteirinha digital',
            'X-SGC-Document-Path' => 'Carteirinhas',
        ]);
    }

    public function credential(Request $request, MemberCardAccess $cards)
    {
        $credential = $this->ownCredential($request);

        return response()->view('wallet.credential', [
            'tenant' => $request->route('tenant'), 'available' => $credential && $cards->hasPdf($credential),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function credentialPdf(Request $request, MemberCardAccess $cards)
    {
        $credential = $this->ownCredential($request);
        abort_unless($credential && $cards->hasPdf($credential), 404, 'Nenhuma carteirinha com código de acesso está disponível.');

        return response($cards->issuedPdf($credential))->withHeaders([
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="minha-carteirinha.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ownCredential(Request $request): ?MemberCardCredential
    {
        $tenant = $request->route('tenant');
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $tenant->active && $user?->status && $user->belongsToTenant($tenant->id), 403);
        $associate = Associate::forTenant($tenant->id)->where('user_id', $user->id)->firstOrFail();

        return MemberCardCredential::where('tenant_id', $tenant->id)->where('associate_id', $associate->id)
            ->whereNull('revoked_at')->latest('id')->first();
    }
}
