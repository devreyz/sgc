<?php

namespace App\Services;

use App\Models\Associate;
use App\Models\ContributionCharge;
use App\Models\ContributionEnrollment;
use App\Models\ContributionPayment;
use App\Models\ContributionPlan;
use App\Models\ContributionSetting;
use App\Models\User;
use App\Services\Services\ServiceMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AssociativeContributions
{
    public function visibleToMember(int $tenantId, int $associateId): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('contribution_settings')) return false;
        return $this->enabled($tenantId) || $this->memberCharges($tenantId, $associateId)->exists();
    }

    public function enabled(int $tenantId): bool
    {
        return ContributionSetting::forTenant($tenantId)->where('enabled', true)->exists();
    }

    public function createPlan(int $tenantId, array $data, User $actor): ContributionPlan
    {
        $this->requireEnabled($tenantId);
        $data = validator($data, [
            'name' => 'required|string|max:120', 'amount' => ['required', 'regex:/\A[0-9]{1,7}(?:\.[0-9]{1,2})?\z/'],
            'interval_months' => 'required|integer|in:1,3,6,12', 'installments' => 'nullable|integer|min:1|max:600',
            'effective_on' => 'nullable|date_format:Y-m-d|before:2100-01-01',
        ])->validate();
        $cents = ServiceMoney::cents($data['amount']);
        if ($cents <= 0) $this->fail('O valor precisa ser maior que zero.');
        $plan = ContributionPlan::create(['tenant_id' => $tenantId, 'name' => trim($data['name']), 'amount_cents' => $cents,
            'interval_months' => $data['interval_months'], 'installments' => $data['installments'] ?? null, 'created_by' => $actor->id,
            ...(!empty($data['effective_on']) ? ['effective_on' => $data['effective_on']] : [])]);
        $this->audit('plan_created', $tenantId, null, $actor, ['plan_id' => $plan->id]);
        return $plan;
    }

    public function enroll(ContributionPlan $plan, int $associateId, string $firstDue, ?string $endOn, User $actor): ContributionEnrollment
    {
        return DB::transaction(function () use ($plan, $associateId, $firstDue, $endOn, $actor) {
            $this->requireEnabled($plan->tenant_id);
            $plan = ContributionPlan::forTenant($plan->tenant_id)->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if (! $plan->active) $this->fail('Este plano foi encerrado.');
            if ($plan->effective_on && $firstDue < $plan->effective_on->toDateString()) $this->fail('O primeiro vencimento deve respeitar o início da vigência.');
            Associate::forTenant($plan->tenant_id)->findOrFail($associateId);
            validator(['first' => $firstDue, 'end' => $endOn], ['first' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before:2100-01-01',
                'end' => 'nullable|date_format:Y-m-d|after_or_equal:first|before:2100-01-01'])->validate();
            $enrollment = ContributionEnrollment::firstOrCreate([
                'tenant_id' => $plan->tenant_id, 'contribution_plan_id' => $plan->id, 'associate_id' => $associateId,
            ], ['first_due_on' => $firstDue, 'end_on' => $endOn, 'created_by' => $actor->id]);
            if ($enrollment->first_due_on->toDateString() !== $firstDue || $enrollment->end_on?->toDateString() !== $endOn) {
                $this->fail('O membro já está vinculado a este plano com outro período.');
            }
            if ($enrollment->wasRecentlyCreated) $this->audit('enrolled', $plan->tenant_id, $associateId, $actor, ['enrollment_id' => $enrollment->id]);
            return $enrollment;
        }, 3);
    }

    public function generate(ContributionEnrollment $enrollment, CarbonImmutable $through): int
    {
        return DB::transaction(function () use ($enrollment, $through) {
            $this->requireEnabled($enrollment->tenant_id);
            $enrollment = ContributionEnrollment::forTenant($enrollment->tenant_id)->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $plan = ContributionPlan::forTenant($enrollment->tenant_id)->whereKey($enrollment->contribution_plan_id)->lockForUpdate()->firstOrFail();
            if ($plan->effective_on?->isFuture()) return 0;
            if ($enrollment->stopped_at || ! $plan->active || ! $enrollment->associate || $enrollment->associate->trashed()) return 0;
            $count = 0;
            $lastSequence = (int) ContributionCharge::forTenant($plan->tenant_id)->where('contribution_enrollment_id', $enrollment->id)->max('sequence');
            for ($sequence = $lastSequence + 1; $sequence <= ($plan->installments ?? 1200); $sequence++) {
                // Always derive from the original date: Jan 31 -> Feb 28 -> Mar 31.
                $due = $enrollment->first_due_on->addMonthsNoOverflow(($sequence - 1) * $plan->interval_months);
                if ($due->gt($through) || ($enrollment->end_on && $due->gt($enrollment->end_on))) break;
                $charge = ContributionCharge::firstOrCreate(['tenant_id' => $plan->tenant_id,
                    'contribution_enrollment_id' => $enrollment->id, 'sequence' => $sequence], [
                    'description' => $plan->name.' · '.$due->format('m/Y'), 'due_on' => $due, 'amount_cents' => $plan->amount_cents,
                ]);
                $count += (int) $charge->wasRecentlyCreated;
            }
            if ($count > 0) {
                app(SecurityAuditService::class)->record('contribution.charges_generated', 'success', [
                    'tenant_id' => $plan->tenant_id, 'associate_id' => $enrollment->associate_id,
                    'context' => ['enrollment_id' => $enrollment->id, 'count' => $count, 'through' => $through->toDateString()],
                ]);
            }
            return $count;
        }, 3);
    }

    public function stop(ContributionEnrollment $enrollment, string $reason, User $actor): void
    {
        validator(['reason' => $reason], ['reason' => 'required|string|min:5|max:500'])->validate();
        DB::transaction(function () use ($enrollment, $reason, $actor) {
            $enrollment = ContributionEnrollment::forTenant($enrollment->tenant_id)->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            if ($enrollment->stopped_at) return;
            $enrollment->update(['stopped_at' => now(), 'stop_reason' => $reason]);
            $this->audit('stopped', $enrollment->tenant_id, $enrollment->associate_id, $actor, ['reason' => $reason]);
        });
    }

    public function waive(ContributionCharge $charge, string $reason, User $actor): void
    {
        validator(['reason' => $reason], ['reason' => 'required|string|min:5|max:500'])->validate();
        DB::transaction(function () use ($charge, $reason, $actor) {
            $charge = ContributionCharge::forTenant($charge->tenant_id)->whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ($charge->paidCents() > 0) $this->fail('Estorne os recebimentos antes de dispensar esta cobrança.');
            if ($charge->waived_at) return;
            $charge->update(['waived_at' => now(), 'waiver_reason' => $reason, 'waived_by' => $actor->id]);
            $this->audit('waived', $charge->tenant_id, $charge->enrollment->associate_id, $actor, ['charge_id' => $charge->id, 'reason' => $reason]);
        });
    }

    public function receive(ContributionCharge $charge, array $data, User $actor): ContributionPayment
    {
        $data = validator($data, ['amount' => ['required', 'regex:/\A[0-9]{1,7}(?:\.[0-9]{1,2})?\z/'],
            'received_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'bank_account_id' => 'required|integer|min:1',
            'payment_method' => 'required|in:dinheiro,pix,transferencia,boleto,cartao,cheque,outro', 'operation_key' => 'required|uuid'])->validate();
        return DB::transaction(function () use ($charge, $data, $actor) {
            $charge = ContributionCharge::forTenant($charge->tenant_id)->whereKey($charge->id)->lockForUpdate()->firstOrFail();
            $cents = ServiceMoney::cents($data['amount']);
            $existing = ContributionPayment::forTenant($charge->tenant_id)->where('operation_key', $data['operation_key'])->first();
            if ($existing) {
                $receipt = $existing->receipt;
                if ((int) $existing->contribution_charge_id !== (int) $charge->id || ServiceMoney::cents($receipt->total_amount) !== $cents
                    || (int) $receipt->bank_account_id !== (int) $data['bank_account_id']
                    || $receipt->received_on->toDateString() !== $data['received_on'] || $receipt->payment_method->value !== $data['payment_method']) {
                    $this->fail('A operação já foi utilizada com outros dados.');
                }
                return $existing;
            }
            if ($charge->waived_at || $cents <= 0 || $cents > $charge->balanceCents()) $this->fail('O pagamento excede o saldo ou a cobrança está dispensada.');
            $associate = $charge->enrollment->associate;
            $receipts = app(FinancialReceiptService::class);
            $receipt = $receipts->createDraft($charge->tenant_id, [
                'payer_type' => 'associate', 'payer_name' => $associate->display_name, 'payer_document' => $associate->cpf_cnpj,
                'received_on' => $data['received_on'], 'bank_account_id' => $data['bank_account_id'], 'payment_method' => $data['payment_method'],
                'manual_amount' => ServiceMoney::decimal($cents), 'purpose' => $charge->description,
            ], $actor);
            $receipt = $receipts->issue($receipt, $actor);
            $payment = ContributionPayment::create(['tenant_id' => $charge->tenant_id, 'contribution_charge_id' => $charge->id,
                'financial_receipt_id' => $receipt->id, 'operation_key' => $data['operation_key']]);
            $this->audit('received', $charge->tenant_id, $associate->id, $actor, ['charge_id' => $charge->id, 'receipt_id' => $receipt->id]);
            return $payment;
        }, 3);
    }

    public function memberCharges(int $tenantId, int $associateId)
    {
        return ContributionCharge::forTenant($tenantId)->whereHas('enrollment', fn ($query) => $query
            ->where('tenant_id', $tenantId)->where('associate_id', $associateId))
            ->with(['enrollment.plan', 'payments.receipt'])->orderByDesc('due_on')->orderByDesc('id');
    }

    public function upcomingForMember(int $tenantId, int $associateId)
    {
        if (! Schema::hasTable('contribution_charges')) return collect();

        return $this->memberCharges($tenantId, $associateId)->withPaymentStatus('open')
            ->reorder('due_on')->orderBy('id')->limit(3)->get();
    }

    /** @return array{pending: int, overdue: int}|null */
    public function monthlyStatusForMember(int $tenantId, int $associateId): ?array
    {
        if (! Schema::hasTable('contribution_charges')) return null;

        $monthly = $this->memberCharges($tenantId, $associateId)->reorder()
            ->whereHas('enrollment.plan', fn ($query) => $query->where('tenant_id', $tenantId)->where('interval_months', 1));

        $open = (clone $monthly)->withPaymentStatus('open')->toBase()
            ->selectRaw('COUNT(*) AS pending, SUM(CASE WHEN due_on < ? THEN 1 ELSE 0 END) AS overdue', [today('America/Sao_Paulo')->toDateString()])
            ->first();

        if ((int) $open->pending === 0 && ! $monthly->exists()) return null;

        return ['pending' => (int) $open->pending, 'overdue' => (int) $open->overdue];
    }

    private function requireEnabled(int $tenantId): void
    {
        if (! $this->enabled($tenantId)) $this->fail('Ative as contribuições nesta organização antes de criar novas cobranças.');
    }

    private function fail(string $message): never { throw ValidationException::withMessages(['contribution' => $message]); }

    private function audit(string $event, int $tenantId, ?int $associateId, User $actor, array $context): void
    {
        app(SecurityAuditService::class)->record('contribution.'.$event, 'success', ['tenant_id' => $tenantId,
            'associate_id' => $associateId, 'actor_user_id' => $actor->id, 'context' => $context]);
    }
}
