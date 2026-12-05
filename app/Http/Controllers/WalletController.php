<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderPayment as Payment;
use App\Models\Tenant;
use App\Services\AssociateFinancialSummaryService;
use App\Services\MemberCardAccess;
use App\Services\MemberCardPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    private function associateFinancial(): AssociateFinancialSummaryService
    {
        return app(AssociateFinancialSummaryService::class);
    }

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

        // Calculate financial summary
        $financialSummary = $this->calculateFinancialSummary($user, $tenant);

        // Get recent transactions
        $recentTransactions = $this->getRecentTransactions($user, $tenant);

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
            'financialSummary' => $financialSummary,
            'recentTransactions' => $recentTransactions,
            'membershipCard' => $membershipCard,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Calculate financial summary for user in tenant.
     */
    private function calculateFinancialSummary($user, $tenant)
    {
        $summary = [
            'total_earned' => 0,
            'total_paid' => 0,
            'pending_payment' => 0,
            'balance' => 0,
            'total_distributed' => 0,
            'total_fees' => 0,
            'unbilled' => 0,
        ];

        // If user is a service provider, calculate earnings
        if ($user->hasAnyRole(['service_provider', 'tratorista', 'motorista', 'diarista', 'tecnico'])) {
            // Get the service provider record for this user
            $serviceProvider = \App\Models\ServiceProvider::where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($serviceProvider) {
                $orders = ServiceOrder::where('tenant_id', $tenant->id)
                    ->where('service_provider_id', $serviceProvider->id)
                    ->get();

                $summary['total_earned'] = $orders->where('provider_payment_status', 'paid')->sum('provider_payment');
                $summary['pending_payment'] = $orders->whereIn('provider_payment_status', ['pending', 'approved'])->sum('provider_payment');
            }
        }

        // If user is an associate, calculate payments made and received
        if ($user->hasRole('associado')) {
            $associate = Associate::where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($associate) {
                $associateSummary = $this->associateFinancial()->summary($tenant->id, $associate->id);
                $summary['total_earned'] += $associateSummary['paid'];
                $summary['pending_payment'] += $associateSummary['receivable'];
                $summary['total_distributed'] = $associateSummary['total_net'];
                $summary['total_fees'] = $associateSummary['total_fees'];
                $summary['unbilled'] = $associateSummary['unbilled'];

                // Payments received by the associate (for services provided)
                $associateProvider = \App\Models\ServiceProvider::where('user_id', $user->id)
                    ->where('tenant_id', $tenant->id)
                    ->first();

                if ($associateProvider) {
                    $providerOrders = ServiceOrder::where('tenant_id', $tenant->id)
                        ->where('service_provider_id', $associateProvider->id)
                        ->get();

                    $summary['total_earned'] += $providerOrders->where('provider_payment_status', 'paid')->sum('provider_payment');
                    $summary['pending_payment'] += $providerOrders->whereIn('provider_payment_status', ['pending', 'approved'])->sum('provider_payment');
                }
            }
        }

        $summary['balance'] = $summary['total_earned'] - $summary['total_paid'];

        return $summary;
    }

    /**
     * Get recent transactions for user in tenant.
     */
    private function getRecentTransactions($user, $tenant)
    {
        $transactions = collect();

        // Get service orders if provider
        if ($user->hasAnyRole(['service_provider', 'tratorista', 'motorista', 'diarista', 'tecnico'])) {
            // Get the service provider record for this user
            $serviceProvider = \App\Models\ServiceProvider::where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($serviceProvider) {
                $orders = ServiceOrder::where('tenant_id', $tenant->id)
                    ->where('service_provider_id', $serviceProvider->id)
                    ->whereNotNull('execution_date')
                    ->whereIn('status', ['in_progress', 'completed', 'approved'])
                    ->with(['service', 'associate'])
                    ->orderBy('execution_date', 'desc')
                    ->limit(10)
                    ->get();

                foreach ($orders as $order) {
                    $transactions->push([
                        'date' => $order->execution_date ?? $order->created_at,
                        'description' => $order->service->name ?? 'Serviço',
                        'project' => $order->associate->name ?? 'N/A',
                        'amount' => $order->provider_payment,
                        'type' => 'income',
                        'status' => $order->provider_payment_status?->value ?? 'pending',
                    ]);
                }
            }
        }

        // Get payments if associate
        if ($user->hasRole('associado')) {
            $associate = Associate::where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($associate) {
                foreach ($this->associateFinancial()->payments($tenant->id, $associate->id, null, 10) as $payment) {
                    $transactions->push([
                        'date' => $payment->payment_date ?? $payment->created_at,
                        'description' => 'Pagamento de comprovante',
                        'project' => $payment->receipt?->project?->title ?? 'Projeto',
                        'amount' => $payment->amount,
                        'type' => 'income',
                        'status' => 'paid',
                    ]);
                }
            }
        }

        return $transactions->sortByDesc('date')->take(10)->values();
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
