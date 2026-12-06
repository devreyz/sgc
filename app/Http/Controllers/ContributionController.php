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
        $filters = $request->validate([
            'associate' => 'nullable|integer|min:1',
            'plan' => 'nullable|integer|min:1',
            'month' => 'nullable|date_format:Y-m',
            'status' => 'nullable|in:open,overdue,paid,waived',
        ]);
        $month = isset($filters['month']) ? CarbonImmutable::createFromFormat('!Y-m', $filters['month']) : null;
        $charges = ContributionCharge::forTenant($tenant->id)->with(['enrollment.associate', 'enrollment.plan', 'payments.receipt'])
            ->when($filters['associate'] ?? null, fn ($q, $id) => $q->whereHas('enrollment', fn ($q) => $q->where('associate_id', $id)))
            ->when($filters['plan'] ?? null, fn ($q, $id) => $q->whereHas('enrollment', fn ($q) => $q->where('contribution_plan_id', $id)))
            ->when($month, fn ($q) => $q->whereBetween('due_on', [$month->toDateString(), $month->endOfMonth()->toDateString()]))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->withPaymentStatus($status))
            ->orderByDesc('due_on')->orderByDesc('id')->paginate(20)->withQueryString();
        $plans = ContributionPlan::forTenant($tenant->id)->latest('id')->get();
        $enrollments = ContributionEnrollment::forTenant($tenant->id)->with(['associate', 'plan'])->latest('id')->paginate(15, ['*'], 'enrollments_page');
        $associates = Associate::forTenant($tenant->id)->with('user')->orderBy('nickname')->get();
        $accounts = BankAccount::forTenant($tenant->id)->where('status', true)->orderBy('name')->get();
        $enabled = $service->enabled($tenant->id);
        $canManageCards = app(TenantSecurityAuthorization::class)->allows($request->user(), $tenant->id, 'access-links.create');
        return response()->view('contributions.index', compact('tenant', 'charges', 'plans', 'enrollments', 'associates', 'accounts', 'enabled', 'canManageCards'))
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
        $service->createPlan($tenant->id, $request->only('name', 'amount', 'interval_months', 'installments', 'effective_on'), $request->user());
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

    public function revise(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['plan_id' => 'required|integer', 'remove' => 'sometimes|boolean',
            'name' => 'required_unless:remove,1|string|max:120', 'amount' => 'required_unless:remove,1|numeric|min:0.01|max:9999999.99',
            'effective_on' => 'required_unless:remove,1|date_format:Y-m-d|after:today|before:2100-01-01',
            'interval_months' => 'required_unless:remove,1|integer|in:1,3,6,12', 'installments' => 'nullable|integer|min:1|max:600']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $data) {
            $plan = ContributionPlan::forTenant($tenant->id)->whereKey($data['plan_id'])->lockForUpdate()->firstOrFail();
            if (! $plan->canRevise()) throw \Illuminate\Validation\ValidationException::withMessages(['plan' => 'Só é possível editar ou excluir antes da vigência e sem cobranças emitidas.']);
            if ($data['remove'] ?? false) {
                ContributionEnrollment::forTenant($tenant->id)->where('contribution_plan_id', $plan->id)->delete();
                $plan->delete();
            } else {
                $earliest = ContributionEnrollment::forTenant($tenant->id)->where('contribution_plan_id', $plan->id)->min('first_due_on');
                if ($earliest && $data['effective_on'] > $earliest) throw \Illuminate\Validation\ValidationException::withMessages(['effective_on' => 'A vigência não pode começar após o primeiro vencimento de uma adesão.']);
                $plan->update(['active' => true, 'name' => $data['name'], 'amount_cents' => \App\Services\Services\ServiceMoney::cents($data['amount']),
                    'effective_on' => $data['effective_on'], 'interval_months' => $data['interval_months'], 'installments' => $data['installments'] ?? null]);
            }
            app(SecurityAuditService::class)->record('contribution.plan_revised', 'success', ['tenant_id' => $tenant->id,
                'context' => ['plan_id' => $plan->id, 'removed' => (bool) ($data['remove'] ?? false)]]);
        });
        return back()->with('status', 'Plano atualizado.');
    }

    public function card(Request $request, \App\Services\MemberCardPdf $pdf)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['associate' => 'required|integer', 'year' => 'nullable|integer|between:2000,2099']);
        $associate = Associate::forTenant($tenant->id)->findOrFail($data['associate']);
        return response($pdf->render($tenant, $associate, $associate->user, true, null, null, isset($data['year']) ? (int) $data['year'] : null))
            ->withHeaders(['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline; filename="carteira-membro.pdf"']);
    }

    public function issueCard(Request $request, \App\Services\MemberCardAccess $access)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['associate' => 'required|integer', 'year' => 'nullable|integer|between:2000,2099']);
        $associate = Associate::forTenant($tenant->id)->findOrFail($data['associate']);
        $bytes = $access->issuePdf($tenant, $associate, $request->user()->id, isset($data['year']) ? (int) $data['year'] : null);
        return response($bytes)->withHeaders(['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'inline; filename="carteira-com-acesso.pdf"', 'Referrer-Policy' => 'no-referrer']);
    }

    public function booklet(Request $request, \App\Services\MemberCardPdf $pdf)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'associate' => 'required|integer',
            'year' => 'required|integer|between:2000,2099',
            'all_months' => 'nullable|boolean',
        ]);
        $associate = Associate::forTenant($tenant->id)->findOrFail($data['associate']);
        $bytes = $pdf->booklet($tenant, $associate, (int) $data['year'], $request->boolean('all_months'));

        return response($bytes)->withHeaders([
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="encarte-mensalidades.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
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
        abort_unless($tenant instanceof Tenant && $tenant->active, 403);
        $associate = $request->attributes->get('member_associate')
            ?? Associate::forTenant($tenant->id)->where('user_id', $request->user()->id)->firstOrFail();
        return response()->view('associate.contributions', ['charges' => $service->memberCharges($tenant->id, $associate->id)->paginate(15),
            'portalRoute' => ['tenant' => $tenant->slug], 'bentoNavigation' => \App\Support\PortalNavigation::make('associate', 'contributions', $tenant,
                app(\App\Services\AssociatePortalActivity::class)->visibility($associate))])
            ->header('Cache-Control', 'no-store, private');
    }
}
