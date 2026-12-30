<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\Tenant;
use App\Services\MemberCardAccess;
use App\Services\MemberCardPdf;
use App\Support\CampoDot;
use App\Support\MemberCardPalette;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SimpleSoftwareIO\QrCode\Generator;

class WalletController extends Controller
{
    /**
     * Show the digital wallet page.
     */
    public function show(Request $request, MemberCardPdf $cards)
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

        $activeCredential = null;
        $hasAccessCredential = false;
        $previewQr = null;
        if ($associate && Schema::hasTable('member_card_credentials')) {
            $activeCredential = MemberCardCredential::query()
                ->where('tenant_id', $tenant->id)
                ->where('associate_id', $associate->id)
                ->whereNull('revoked_at')
                ->latest('id')
                ->first();
            $hasAccessCredential = $activeCredential !== null;
        }

        if ($associate) {
            try {
                $validationUrl = $activeCredential
                    ? route('member-card.compact', ['compact' => CampoDot::compact($activeCredential->identifier)])
                    : (filled($associate->validation_token)
                        ? route('member-card.validate', ['token' => $associate->validation_token])
                        : null);
                if ($validationUrl) {
                    $previewQr = 'data:image/svg+xml;base64,'.base64_encode(
                        (string) (new Generator)->format('svg')->size(220)->margin(2)->errorCorrection('L')->generate($validationUrl)
                    );
                }
            } catch (\Throwable) {
                $previewQr = null;
            }
        }

        $organizationAddress = trim(implode(', ', array_filter([
            trim(implode(' ', array_filter([$tenant->address, $tenant->address_number]))),
            $tenant->neighborhood,
            trim(($tenant->city ?? '').($tenant->state ? '/'.$tenant->state : '')),
            $tenant->zip_code,
        ])));
        $memberAddress = $associate ? trim(implode(', ', array_filter([
            $associate->address,
            $associate->district,
            trim(($associate->city ?? '').($associate->state ? '/'.$associate->state : '')),
            $associate->zip_code,
        ]))) : '';
        $presidentName = $tenant->legal_representative_name
            && str_contains(mb_strtolower((string) $tenant->legal_representative_role), 'presid')
            ? $tenant->legal_representative_name
            : null;

        return response()->view('wallet.show', [
            'user' => $user,
            'tenant' => $tenant,
            'associate' => $associate,
            'memberDisplayName' => $associate?->display_name ?? $user->getTenantName($tenant->id),
            'membershipCard' => $membershipCard,
            'palette' => MemberCardPalette::for($tenant),
            'logo' => $cards->logo($tenant),
            'activeCredential' => $activeCredential,
            'hasAccessCredential' => $hasAccessCredential,
            'organizationAddress' => $organizationAddress,
            'memberAddress' => $memberAddress,
            'presidentName' => $presidentName,
            'previewQr' => $previewQr,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Generate printable membership card (including CampoDot optical access code for the authenticated member).
     */
    public function printCard(Request $request, MemberCardPdf $cards, MemberCardAccess $access)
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
        $cutMarks = $request->boolean('cut_marks', true);
        $withAccess = $request->boolean('access', true);
        $pdfBytes = null;

        if ($withAccess && Schema::hasTable('member_card_credentials')) {
            $current = MemberCardCredential::query()
                ->where('tenant_id', $tenant->id)
                ->where('associate_id', $associate->id)
                ->whereNull('revoked_at')
                ->latest('id')
                ->first();

            if ($current && str_starts_with($current->code_hash, CampoDot::REPRINTABLE_PREFIX)) {
                $code = CampoDot::reprintCode($current->identifier);
                $pdfBytes = $cards->render($tenant, $associate, $user, $cutMarks, $current, $code, $year ? (int) $year : null);
            } elseif ($current && $access->hasPdf($current) && $cutMarks) {
                $pdfBytes = $access->issuedPdf($current, $year ? (int) $year : null);
            } elseif (! $current) {
                [$credential, $code] = $access->issue($associate, (int) $user->id);
                $pdfBytes = $cards->render($tenant, $associate, $user, $cutMarks, $credential, $code, $year ? (int) $year : null);
            }
        }

        $pdfBytes ??= $cards->render($tenant, $associate, $user, $cutMarks, null, null, $year ? (int) $year : null);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="carteirinha-sgc.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Origin' => 'generated',
            'X-SGC-Document-Title' => 'Carteirinha digital',
            'X-SGC-Document-Path' => 'Carteirinhas',
        ]);
    }
}
