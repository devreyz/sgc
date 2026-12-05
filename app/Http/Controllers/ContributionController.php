<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\BankAccount;
use App\Models\ContributionCharge;
use App\Models\ContributionEnrollment;
use App\Models\ContributionPayment;
use App\Models\ContributionPlan;
use App\Models\ContributionSetting;
use App\Models\Tenant;
use App\Services\AssociativeContributions;
use App\Services\FinancialReceiptService;
use App\Services\SecurityAuditService;
use App\Services\TenantSecurityAuthorization;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class ContributionController extends Controller
{
    private function tenant(Request $request): Tenant
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active && $request->user()?->status, 403);
        app(TenantSecurityAuthorization::class)->authorize($request->user(), $tenant->id, 'manage_associative_contributions');
        return $tenant;
    }

    public function index(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $filters = $request->validate(['associate' => 'nullable|integer|min:1', 'plan' => 'nullable|integer|min:1']);
        $charges = ContributionCharge::forTenant($tenant->id)->with(['enrollment.associate', 'enrollment.plan', 'payments.receipt'])
            ->when($filters['associate'] ?? null, fn ($q, $id) => $q->whereHas('enrollment', fn ($q) => $q->where('associate_id', $id)))
            ->when($filters['plan'] ?? null, fn ($q, $id) => $q->whereHas('enrollment', fn ($q) => $q->where('contribution_plan_id', $id)))
            ->orderByDesc('due_on')->orderByDesc('id')->paginate(20)->withQueryString();
        $plans = ContributionPlan::forTenant($tenant->id)->latest('id')->get();
        $enrollments = ContributionEnrollment::forTenant($tenant->id)->with(['associate', 'plan'])->latest('id')->paginate(15, ['*'], 'enrollments_page');
        $associates = Associate::forTenant($tenant->id)->with('user')->orderBy('nickname')->get();
        $accounts = BankAccount::forTenant($tenant->id)->where('status', true)->orderBy('name')->get();
        $enabled = $service->enabled($tenant->id);
        return response()->view('contributions.index', compact('tenant', 'charges', 'plans', 'enrollments', 'associates', 'accounts', 'enabled'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function settings(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ContributionSetting::updateOrCreate(['tenant_id' => $tenant->id], $data);
        app(SecurityAuditService::class)->record('contribution.settings', 'success', ['tenant_id' => $tenant->id, 'context' => $data]);
        return back()->with('status', 'Configuração atualizada.');
    }

    public function plan(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $service->createPlan($tenant->id, $request->only('name', 'amount', 'interval_months', 'installments'), $request->user());
        return back()->with('status', 'Plano criado.');
    }

    public function enroll(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['plan_id' => 'required|integer', 'associate_id' => 'required|integer',
            'first_due_on' => 'required|date_format:Y-m-d', 'end_on' => 'nullable|date_format:Y-m-d']);
        $plan = ContributionPlan::forTenant($tenant->id)->findOrFail($data['plan_id']);
        $enrollment = $service->enroll($plan, $data['associate_id'], $data['first_due_on'], $data['end_on'] ?? null, $request->user());
        $service->generate($enrollment, CarbonImmutable::today('America/Sao_Paulo')->endOfMonth());
        return back()->with('status', 'Adesão registrada. As cobranças até o fim do mês foram geradas.');
    }

    public function close(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['plan_id' => 'required|integer']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $data) {
            $plan = ContributionPlan::forTenant($tenant->id)->whereKey($data['plan_id'])->lockForUpdate()->firstOrFail();
            $plan->update(['active' => false]);
            app(SecurityAuditService::class)->record('contribution.plan_closed', 'success', ['tenant_id' => $tenant->id, 'context' => ['plan_id' => $plan->id]]);
        });
        return back()->with('status', 'Plano encerrado. Novas adesões e parcelas foram interrompidas.');
    }

    public function generate(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['through' => 'required|date_format:Y-m-d|before:2100-01-01']);
        $count = 0;
        foreach (ContributionEnrollment::forTenant($tenant->id)->whereNull('stopped_at')->cursor() as $enrollment) {
            $count += $service->generate($enrollment, CarbonImmutable::parse($data['through'], 'America/Sao_Paulo'));
        }
        return back()->with('status', $count.' novas cobranças geradas.');
    }

    public function stop(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['enrollment_id' => 'required|integer', 'reason' => 'required|string|min:5|max:500']);
        $service->stop(ContributionEnrollment::forTenant($tenant->id)->findOrFail($data['enrollment_id']), $data['reason'], $request->user());
        return back()->with('status', 'Adesão encerrada. As cobranças já emitidas foram preservadas.');
    }

    public function waive(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['charge_id' => 'required|integer', 'reason' => 'required|string|min:5|max:500']);
        $service->waive(ContributionCharge::forTenant($tenant->id)->findOrFail($data['charge_id']), $data['reason'], $request->user());
        return back()->with('status', 'Cobrança dispensada.');
    }

    public function receive(Request $request, AssociativeContributions $service)
    {
        $tenant = $this->tenant($request);
        $request->validate(['charge_id' => 'required|integer']);
        $service->receive(ContributionCharge::forTenant($tenant->id)->findOrFail($request->input('charge_id')),
            $request->only('amount', 'received_on', 'bank_account_id', 'payment_method', 'operation_key'), $request->user());
        return back()->with('status', 'Recebimento registrado e recibo emitido.');
    }

    public function reverse(Request $request, FinancialReceiptService $receipts)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['payment_id' => 'required|integer', 'reason' => 'required|string|min:10|max:500']);
        $payment = ContributionPayment::forTenant($tenant->id)->findOrFail($data['payment_id']);
        $receipts->cancel($payment->receipt, $request->user(), $data['reason']);
        return back()->with('status', 'Recebimento estornado e saldo reaberto.');
    }

    public function member(Request $request, AssociativeContributions $service)
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active && $request->user()?->status, 403);
        $associate = Associate::forTenant($tenant->id)->where('user_id', $request->user()->id)->firstOrFail();
        return response()->view('associate.contributions', ['charges' => $service->memberCharges($tenant->id, $associate->id)->paginate(15),
            'portalRoute' => ['tenant' => $tenant->slug], 'bentoNavigation' => \App\Support\PortalNavigation::make('associate', 'ledger', $tenant)])
            ->header('Cache-Control', 'no-store, private');
    }
}
