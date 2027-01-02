<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\CustomerReceiptStatus;
use App\Models\BankAccount;
use App\Models\CashMovement;
use App\Models\CustomerBillingReceipt;
use App\Models\CustomerReceiptPayment;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\User;
use App\Services\Accounting\BillingAuthorizationValidityService;
use App\Support\FinancialAmount;
use App\Support\FinancialPrecisionPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Serviço central do fluxo de contas a receber (comprador).
 *
 * Fluxo: Distribuições → Comprovante (snapshot) → Recebimento → CashMovement INCOME
 *
 * Regra de unicidade:
 *   Uma distribuição pode estar em UM ÚNICO comprovante de comprador em status PAID.
 *   Distribuições em rascunho/pendente podem ser realocadas.
 *
 * Responsabilidades:
 *  - computeSnapshot:      calcula o resumo financeiro das distribuições
 *  - freezeReceipt:        congela o snapshot e vincula as distribuições
 *  - payReceipt:           registra o recebimento, cria CashMovement INCOME
 *  - validateDistributions: verifica se as distribuições podem ser vinculadas
 */
class CustomerBillingReceiptService
{
    private readonly FinancialDistributionInvariantService $integrity;

    private readonly CustomerBillingProjectContextService $projectContext;

    public function __construct(
        private readonly CustomerBillingLineConsolidator $lineConsolidator,
        ?FinancialDistributionInvariantService $integrity = null,
        ?CustomerBillingProjectContextService $projectContext = null,
    ) {
        $this->integrity = $integrity ?? new FinancialDistributionInvariantService;
        $this->projectContext = $projectContext ?? new CustomerBillingProjectContextService;
    }

    /**
     * Exclui com segurança um rascunho e libera suas distribuições para uma
     * nova cobrança. A operação é atômica para nunca deixar uma distribuição
     * liberada se a exclusão do comprovante falhar.
     *
     * @throws \DomainException quando o comprovante já possui efeito financeiro
     *                          ou histórico de autorização.
     */
    public function discardDraftReceipt(CustomerBillingReceipt $receipt): void
    {
        DB::transaction(function () use ($receipt): void {
            $lockedReceipt = CustomerBillingReceipt::withoutGlobalScopes()
                ->whereKey($receipt->getKey())
                ->where('tenant_id', $receipt->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedReceipt->isEditable()) {
                throw new \DomainException('Somente cobranças em rascunho podem ser excluídas.');
            }

            if ((float) ($lockedReceipt->amount_paid ?? 0) > 0
                || (Schema::hasTable('customer_receipt_payments')
                    && DB::table('customer_receipt_payments')
                        ->where('customer_billing_receipt_id', $lockedReceipt->id)
                        ->exists())) {
                throw new \DomainException('Esta cobrança possui recebimentos registrados e não pode ser excluída.');
            }

            if (Schema::hasTable('billing_authorizations')
                && DB::table('billing_authorizations')
                    ->where('customer_billing_receipt_id', $lockedReceipt->id)
                    ->exists()) {
                throw new \DomainException('Esta cobrança possui histórico de autorização e não pode ser excluída.');
            }

            // A fonte de verdade é o vínculo atual, não o snapshot delivery_ids.
            // Assim, todo vínculo ativo é liberado, inclusive em registros legados.
            ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $lockedReceipt->tenant_id)
                ->where('billing_receipt_id', $lockedReceipt->id)
                ->lockForUpdate()
                ->get(['id']);

            ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $lockedReceipt->tenant_id)
                ->where('billing_receipt_id', $lockedReceipt->id)
                ->update(['billing_receipt_id' => null]);

            if (Schema::hasTable('customer_billing_receipt_projects')) {
                DB::table('customer_billing_receipt_projects')
                    ->where('tenant_id', $lockedReceipt->tenant_id)
                    ->where('customer_billing_receipt_id', $lockedReceipt->id)
                    ->delete();
            }

            if (! $lockedReceipt->delete()) {
                throw new \RuntimeException('Não foi possível excluir a cobrança em rascunho.');
            }
        }, 5);
    }

    /**
     * Cancela a emissão ainda não recebida para permitir corrigir as entregas.
     * A seleção antiga não pode continuar reservando distribuições incorretas.
     */
    public function reopenForCorrection(CustomerBillingReceipt $receipt, User $actor): CustomerBillingReceipt
    {
        return DB::transaction(function () use ($receipt, $actor): CustomerBillingReceipt {
            $locked = CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $receipt->tenant_id)
                ->lockForUpdate()->findOrFail($receipt->id);

            if ($locked->status !== CustomerReceiptStatus::PENDING_PAYMENT) {
                throw new \DomainException('Somente faturamentos emitidos e ainda não recebidos podem voltar a rascunho.');
            }
            if (bccomp((string) ($locked->amount_paid ?? '0'), '0', 2) !== 0
                || (Schema::hasTable('customer_receipt_payments')
                    && DB::table('customer_receipt_payments')
                        ->where('customer_billing_receipt_id', $locked->id)->exists())) {
                throw new \DomainException('Esta cobrança possui recebimentos. Estorne-os pelo fluxo financeiro antes de corrigir o faturamento.');
            }

            $distributions = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $locked->tenant_id)
                ->where('billing_receipt_id', $locked->id)
                ->orderBy('id')->lockForUpdate()->get(['id']);

            app(FinancialDocumentIdentityService::class)->invalidateDocument(
                $locked,
                'Faturamento reaberto para correção de entregas e distribuições.',
                $actor,
            );
            if (Schema::hasTable('cloud_documents')) {
                DB::table('cloud_documents')
                    ->where('tenant_id', $locked->tenant_id)
                    ->where('documentable_type', $locked->getMorphClass())
                    ->where('documentable_id', $locked->id)
                    ->where('document_type', 'customer_billing_receipt')
                    ->update(['status' => 'obsolete', 'updated_at' => now()]);
            }

            ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $locked->tenant_id)
                ->whereIn('id', $distributions->pluck('id'))
                ->where('billing_receipt_id', $locked->id)
                ->update(['billing_receipt_id' => null]);

            $locked->forceFill([
                'status' => CustomerReceiptStatus::DRAFT,
                'delivery_ids' => [],
                'total_gross' => 0,
                'total_fees' => 0,
                'total_net' => 0,
                'fee_snapshot' => null,
            ])->save();

            app(BillingAuthorizationValidityService::class)->invalidateIfChanged(
                $locked, $actor, 'O faturamento voltou a rascunho para correção.'
            );
            activity()->performedOn($locked)->causedBy($actor)->withProperties([
                'tenant_id' => $locked->tenant_id,
                'released_distribution_ids' => $distributions->pluck('id')->all(),
            ])->log('Faturamento reaberto para correção');

            return $locked->fresh();
        }, 5);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Snapshot financeiro
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Calcula o resumo financeiro de um conjunto de distribuições.
     *
     * Regra de taxas do cliente:
     *   - Somente as customer_project_fees do projeto são consideradas.
     *   - Se não houver nenhuma taxa configurada, nenhuma dedução é aplicada
     *     (bruto = líquido). Nunca usa as taxas do associado como fallback.
     *
     * @return array{
     *   total_gross: string,
     *   total_fees: string,
     *   total_net: string,
     *   fee_snapshot: array,
     * }
     */
    public function computeSnapshot(Collection $distributions, SalesProject $project): array
    {
        $consolidated = $this->lineConsolidator->consolidate($distributions, $project);

        $feeSnapshot = [
            'fees' => $consolidated['fees'],
            'total_discounts' => $consolidated['total_discounts'],
            'total_accruals' => $consolidated['total_accruals'],
            'total_fee' => $consolidated['total_fees'],
            'distribution_count' => $distributions->count(),
            'fee_source' => $consolidated['fees'] !== [] ? 'customer_project_fees' : 'no_fees',
            'document_lines' => $consolidated['lines'],
            'rounding' => isset($consolidated['precision_policy']['compatibility_boundary_scale'])
                ? 'CONAB_PER_CONSOLIDATED_LINE' : 'HALF_UP_PER_CONSOLIDATED_LINE',
            'precision_policy' => $consolidated['precision_policy'],
            'snapshot_version' => 2,
        ];

        return [
            'total_gross' => $consolidated['total_gross'],
            'total_fees' => $consolidated['total_fees'],
            'total_net' => $consolidated['total_net'],
            'fee_snapshot' => $feeSnapshot,
        ];
    }

    /**
     * Calcula cada projeto com suas próprias regras de taxas e consolida o
     * resultado em um único snapshot financeiro auditável.
     *
     * @param  Collection<int, ProductionDelivery>  $distributions
     * @param  Collection<int, SalesProject>  $projects
     */
    public function computeSnapshotForProjects(Collection $distributions, Collection $projects): array
    {
        if ($projects->isNotEmpty()) {
            $tenant = (int) $projects->first()->tenant_id;
            if ($projects->contains(fn (SalesProject $project) => (int) $project->tenant_id !== $tenant)
                || $projects->pluck('id')->duplicates()->isNotEmpty()) {
                throw new \DomainException('Os projetos da cobrança devem ser distintos e pertencer à mesma organização.');
            }
            app(ProjectFinancialPolicyResolver::class)->assertDistributions($distributions, $tenant, $projects->pluck('id')->all());
        } elseif ($distributions->isNotEmpty()) {
            throw new \DomainException('A cobrança precisa identificar os projetos das distribuições.');
        }

        if ($projects->count() === 1) {
            $snapshot = $this->computeSnapshot($distributions, $projects->first());
            $snapshot['fee_snapshot']['project_ids'] = [(int) $projects->first()->id];

            return $snapshot;
        }

        $totalGross = '0';
        $totalFees = '0';
        $totalNet = '0';
        $totalDiscounts = '0';
        $totalAccruals = '0';
        $projectSnapshots = [];
        $aggregatedFees = collect();
        $documentLines = [];

        foreach ($projects as $project) {
            $projectDistributions = $distributions->where('sales_project_id', $project->id)->values();
            $calculated = $this->computeSnapshot($projectDistributions, $project);
            $feeSnapshot = $calculated['fee_snapshot'];
            $documentLines = array_merge($documentLines, $feeSnapshot['document_lines'] ?? []);

            $projectSnapshots[(string) $project->id] = [
                'project_id' => (int) $project->id,
                'title' => (string) $project->title,
                'type' => (string) $project->type,
                'period_from' => $projectDistributions->pluck('delivery_date')->filter()->min()?->format('Y-m-d'),
                'period_to' => $projectDistributions->pluck('delivery_date')->filter()->max()?->format('Y-m-d'),
                'total_gross' => $calculated['total_gross'],
                'total_fees' => $calculated['total_fees'],
                'total_net' => $calculated['total_net'],
                'fees' => $feeSnapshot['fees'],
                'total_discounts' => $feeSnapshot['total_discounts'],
                'total_accruals' => $feeSnapshot['total_accruals'],
                'distribution_count' => $projectDistributions->count(),
                'precision_policy' => $feeSnapshot['precision_policy'],
            ];

            foreach ($feeSnapshot['fees'] as $fee) {
                $key = implode('|', [
                    $fee['id'] ?? 'custom', $fee['name'] ?? '', $fee['type'] ?? '', $fee['nature'] ?? '', $fee['rate'] ?? '',
                ]);
                $existing = $aggregatedFees->get($key, array_merge($fee, [
                    'amount' => '0',
                    'project_ids' => [],
                ]));
                $existing['amount'] = bcadd((string) $existing['amount'], (string) ($fee['amount'] ?? 0), 8);
                $existing['project_ids'] = collect($existing['project_ids'])
                    ->push((int) $project->id)->unique()->values()->all();
                $aggregatedFees->put($key, $existing);
            }

            $totalGross = bcadd($totalGross, $calculated['total_gross'], 8);
            $totalFees = bcadd($totalFees, $calculated['total_fees'], 8);
            $totalNet = bcadd($totalNet, $calculated['total_net'], 8);
            $totalDiscounts = bcadd($totalDiscounts, $feeSnapshot['total_discounts'], 8);
            $totalAccruals = bcadd($totalAccruals, $feeSnapshot['total_accruals'], 8);
        }

        $profiles = collect($projectSnapshots)->pluck('precision_policy.profile')->unique();
        $commonPolicy = $profiles->count() === 1
            ? array_diff_key(reset($projectSnapshots)['precision_policy'], ['project_type' => true, 'approval_reference' => true])
            : null;

        return [
            'total_gross' => $totalGross,
            'total_fees' => $totalFees,
            'total_net' => $totalNet,
            'fee_snapshot' => [
                'fees' => $aggregatedFees->values()->all(),
                'total_discounts' => $totalDiscounts,
                'total_accruals' => $totalAccruals,
                'total_fee' => $totalFees,
                'distribution_count' => $distributions->count(),
                'fee_source' => 'customer_project_fees_by_project',
                'project_ids' => $projects->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'project_snapshots' => $projectSnapshots,
                'document_lines' => $documentLines,
                'rounding' => match ($commonPolicy['profile'] ?? null) {
                    FinancialPrecisionPolicy::STANDARD => 'HALF_UP_PER_CONSOLIDATED_LINE',
                    FinancialPrecisionPolicy::CONAB_H06, FinancialPrecisionPolicy::CONAB_H07 => 'CONAB_PER_CONSOLIDATED_LINE',
                    default => 'PER_PROJECT',
                },
                'precision_policy' => $commonPolicy,
                'snapshot_version' => 2,
            ],
        ];
    }

    /**
     * Calcula o snapshot de um rascunho a partir de IDs já validados, sem
     * aceitar registros removidos ou pertencentes a outro tenant/projeto.
     */
    public function computeDraftSnapshotForIds(int $tenantId, array $distributionIds, Collection $projects): array
    {
        $ids = collect($distributionIds)->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        $projectIds = $projects->pluck('id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [
                'total_gross' => '0.00',
                'total_fees' => '0.00',
                'total_net' => '0.00',
                'fee_snapshot' => [
                    'fees' => [],
                    'total_discounts' => '0.00',
                    'total_accruals' => '0.00',
                    'total_fee' => '0.00',
                    'distribution_count' => 0,
                    'fee_source' => 'no_fees',
                    'project_ids' => $projectIds->all(),
                    'document_lines' => [],
                    'rounding' => 'HALF_UP_PER_CONSOLIDATED_LINE',
                    'snapshot_version' => 2,
                ],
            ];
        }

        $distributions = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('sales_project_id', $projectIds)
            ->whereNotNull('parent_delivery_id')
            ->whereExists(function ($parent): void {
                $parent->selectRaw('1')
                    ->from('production_deliveries as billing_parent')
                    ->whereColumn('billing_parent.id', 'production_deliveries.parent_delivery_id')
                    ->whereColumn('billing_parent.tenant_id', 'production_deliveries.tenant_id')
                    ->whereColumn('billing_parent.sales_project_id', 'production_deliveries.sales_project_id')
                    ->whereNull('billing_parent.parent_delivery_id')
                    ->whereNull('billing_parent.deleted_at');
            })
            ->whereIn('id', $ids)
            ->with('product:id,tenant_id,name,unit,ncm')
            ->get();

        if ($distributions->count() !== $ids->count()) {
            throw new \RuntimeException('Uma ou mais distribuições selecionadas não estão disponíveis neste tenant e conjunto de projetos.');
        }

        return $this->computeSnapshotForProjects($distributions, $projects);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Congelar comprovante
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Congela o snapshot financeiro no comprovante e vincula as distribuições.
     *
     * ── Segurança (Fase 4) ──────────────────────────────────────────────────
     * Dentro da transação, aplica SELECT FOR UPDATE nas linhas das distribuições
     * antes de qualquer escrita. Isso garante exclusividade: se dois processos
     * simultâneos tentarem congelar as mesmas distribuições, o segundo será
     * bloqueado até o primeiro terminar, e então falhará ao detectar
     * billing_receipt_id já preenchido.
     *
     * Após o UPDATE, verifica se o número de linhas afetadas bate com o esperado.
     * Se não bater, lança exceção e a transação é revertida.
     *
     * @throws \RuntimeException Se alguma distribuição já estiver em comprovante PAGO
     *                           ou se houver race condition detectada.
     */
    public function freezeReceipt(
        CustomerBillingReceipt $receipt,
        Collection $distributions,
        SalesProject $project
    ): void {
        $ids = $distributions->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        if (empty($ids)) {
            throw new \RuntimeException('Nenhuma distribuição selecionada para o comprovante.');
        }

        DB::transaction(function () use ($receipt, $project, $ids) {
            $lockedReceipt = CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $receipt->tenant_id)
                ->where('sales_project_id', $receipt->sales_project_id)
                ->lockForUpdate()
                ->findOrFail($receipt->id);

            if (! $lockedReceipt->isEditable()) {
                $frozenIds = collect($lockedReceipt->delivery_ids ?? [])->map(fn ($id): int => (int) $id)->sort()->values()->all();
                if ($frozenIds === $ids) {
                    return; // repeticao idempotente da mesma emissao
                }

                throw new \RuntimeException('Este faturamento já foi emitido e suas linhas financeiras são imutáveis.');
            }

            $this->integrity->assertProjectContext(
                $project,
                (int) $lockedReceipt->tenant_id,
                (int) $lockedReceipt->sales_project_id,
            );
            $receiptProjectIds = $lockedReceipt->projectIds();
            $projects = count($receiptProjectIds) === 1 && (int) $receiptProjectIds[0] === (int) $project->id
                ? collect([$project])
                : $this->projectContext->projectsForReceipt($lockedReceipt);

            // ── 1. Pessimistic lock: bloqueia as linhas para escrita exclusiva ──
            $locked = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $receipt->tenant_id)
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get([
                    'id',
                    'parent_delivery_id',
                    'tenant_id',
                    'sales_project_id',
                    'associate_id',
                    'customer_id',
                    'product_id',
                    'delivery_date',
                    'quantity',
                    'unit_price',
                    'gross_value',
                    'status',
                    'billing_receipt_id',
                ]);

            // ── 2. Validação DENTRO da transação (após lock, antes do UPDATE) ──
            if ($locked->count() !== count($ids)) {
                throw new \RuntimeException('Uma ou mais distribuicoes selecionadas nao existem neste tenant.');
            }
            if (Schema::hasTable('products')) {
                $locked->load('product:id,name,unit,ncm');
            }

            $this->integrity->assertCommonProjects($locked, $projects, (int) $receipt->tenant_id);
            $this->integrity->assertCustomerRecipient(
                $locked,
                (int) $receipt->tenant_id,
                $lockedReceipt->customer_id ? (int) $lockedReceipt->customer_id : null,
                $lockedReceipt->organization_id ? (int) $lockedReceipt->organization_id : null,
            );
            $this->projectContext->assertDistributionCoverage(
                $projects,
                $locked,
                (int) $receipt->tenant_id,
                $lockedReceipt->customer_id ? (int) $lockedReceipt->customer_id : null,
                $lockedReceipt->organization_id ? (int) $lockedReceipt->organization_id : null,
            );

            $alreadyClaimed = $locked->filter(function ($d) use ($receipt) {
                // Já vinculada a OUTRO comprovante (não o atual)
                return ! is_null($d->billing_receipt_id)
                    && (int) $d->billing_receipt_id !== (int) $receipt->id;
            });

            if ($alreadyClaimed->isNotEmpty()) {
                throw new \RuntimeException(
                    'As distribuicoes a seguir ja pertencem a outra cobranca de cliente: '
                    .$alreadyClaimed->pluck('id')->implode(', ')
                );
            }

            $snapshot = $this->computeSnapshotForProjects($locked, $projects);
            $dates = $locked->pluck('delivery_date')->filter()->sort();

            // ── 3. Snapshot no comprovante ─────────────────────────────────────
            $receiptUpdate = [
                'total_gross' => $snapshot['total_gross'],
                'total_fees' => $snapshot['total_fees'],
                'total_net' => $snapshot['total_net'],
                'fee_snapshot' => $snapshot['fee_snapshot'],
                'delivery_ids' => $ids,
                'status' => CustomerReceiptStatus::PENDING_PAYMENT->value,
            ];
            if (Schema::hasColumn('customer_billing_receipts', 'from_date')) {
                $receiptUpdate['from_date'] = $dates->first()?->format('Y-m-d');
            }
            if (Schema::hasColumn('customer_billing_receipts', 'to_date')) {
                $receiptUpdate['to_date'] = $dates->last()?->format('Y-m-d');
            }
            $lockedReceipt->updateQuietly($receiptUpdate);

            // ── 4. Vincular distribuições (apenas as que ainda não têm vínculo ativo) ─
            $freeIds = $locked
                ->filter(fn ($d) => is_null($d->billing_receipt_id) || $d->billing_receipt_id === $receipt->id)
                ->pluck('id')
                ->all();

            if (! empty($freeIds)) {
                $affected = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $lockedReceipt->tenant_id)
                    ->whereIn('id', $freeIds)
                    ->where(function ($query) use ($lockedReceipt): void {
                        $query->whereNull('billing_receipt_id')
                            ->orWhere('billing_receipt_id', $lockedReceipt->id);
                    })
                    ->update(['billing_receipt_id' => $lockedReceipt->id]);

                // ── 5. Verificação de integridade: detecta race condition residual ──
                if ($affected !== count($freeIds)) {
                    throw new \RuntimeException(
                        'Race condition detectada: apenas '.$affected.' de '.count($freeIds)
                        .' distribuições foram vinculadas. Tente novamente.'
                    );
                }
            }
        }, 5);

        app(FinancialDocumentIdentityService::class)->ensure(
            CustomerBillingReceipt::withoutGlobalScopes()->findOrFail($receipt->id),
            Auth::user(),
        );

        try {
            $freshReceipt = CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $receipt->tenant_id)
                ->findOrFail($receipt->id);
            app(BillingAuthorizationValidityService::class)->invalidateIfChanged(
                $freshReceipt,
                Auth::user(),
                'A cobrança foi recomposta a partir de suas distribuições.'
            );
        } catch (\Throwable $exception) {
            Log::error('Falha ao verificar autorização após recompor cobrança.', [
                'tenant_id' => $receipt->tenant_id,
                'receipt_id' => $receipt->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Receber comprovante (INCOME)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Registra o recebimento de um comprovante de cliente.
     *
     * O que acontece:
     *  1. Cria UM CashMovement de tipo INCOME (entrada no caixa)
     *  2. Atualiza o saldo da conta bancária (+ valor líquido)
     *  3. Marca o comprovante como PAID
     *  4. Mantem o estado do recebimento no comprovante e nas parcelas, sem reutilizar billing_status
     *
     * @param  array{
     *   payment_date: string|null,
     *   payment_method: string|null,
     *   bank_account_id: int|null,
     *   document_number: string|null,
     *   notes: string|null,
     * } $data
     *
     * @throws \RuntimeException Se o comprovante já foi pago ou sem valor líquido.
     */
    /**
     * Registra um recebimento (total ou parcial) para o comprovante.
     *
     * @param  array{
     *   amount: float|string,
     *   operation_key: string,
     *   payment_date: string,
     *   payment_method: string|null,
     *   bank_account_id: int|null,
     *   document_number: string|null,
     *   notes: string|null,
     * } $data
     */
    public function addPayment(CustomerBillingReceipt $receipt, array $data): void
    {
        if (session()->has('tenant_id') && (int) session('tenant_id') !== (int) $receipt->tenant_id) {
            throw new \RuntimeException('A cobranca nao pertence ao tenant atual.');
        }

        try {
            $amount = FinancialAmount::paymentCents($data['amount'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            throw new \RuntimeException('Informe um valor de pagamento válido.', previous: $exception);
        }
        if (bccomp($amount, '0', 2) <= 0) {
            throw new \RuntimeException('O valor do recebimento deve ser maior que zero.');
        }
        $operationKey = strtolower(trim((string) ($data['operation_key'] ?? '')));
        if (! Str::isUuid($operationKey)) {
            throw new \RuntimeException('A chave tecnica desta operacao e invalida. Reabra o formulario e tente novamente.');
        }
        $paymentDate = $data['payment_date'] ?? now()->toDateString();

        DB::transaction(function () use ($receipt, $data, $amount, $operationKey, $paymentDate) {
            $lockedReceipt = CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $receipt->tenant_id)
                ->lockForUpdate()
                ->findOrFail($receipt->id);

            $existingOperation = CustomerReceiptPayment::withoutGlobalScopes()
                ->where('tenant_id', $lockedReceipt->tenant_id)
                ->where('operation_key', $operationKey)
                ->lockForUpdate()
                ->first();

            if ($existingOperation) {
                if ((int) $existingOperation->customer_billing_receipt_id === (int) $lockedReceipt->id
                    && bccomp((string) $existingOperation->amount, $amount, 2) === 0) {
                    return;
                }

                throw new \RuntimeException('Esta chave tecnica ja foi usada em outra operacao financeira.');
            }

            if (! $lockedReceipt->status->awaitsPayment()) {
                throw new \RuntimeException('A cobranca nao esta disponivel para recebimento.');
            }

            if ($lockedReceipt->organization_id && ! app(BillingAuthorizationValidityService::class)->isValid($lockedReceipt)) {
                throw new \RuntimeException('A organização compradora precisa autorizar a versão atual antes do recebimento.');
            }

            $netValue = FinancialAmount::cents($lockedReceipt->total_net);
            if (bccomp($netValue, '0', 2) <= 0) {
                throw new \RuntimeException('A cobranca nao possui valor liquido congelado.');
            }

            $paymentRows = CustomerReceiptPayment::query()
                ->where('tenant_id', $lockedReceipt->tenant_id)
                ->where('customer_billing_receipt_id', $lockedReceipt->id)
                ->lockForUpdate()
                ->get(['id', 'amount', 'document_number']);
            $paid = $paymentRows->reduce(
                fn (string $total, $payment): string => bcadd($total, FinancialAmount::cents($payment->amount), 2),
                '0.00',
            );
            $remaining = FinancialAmount::remaining($netValue, $paid);

            if (bccomp($amount, $remaining, 2) > 0) {
                throw new \RuntimeException(
                    'O valor informado excede o saldo restante de R$ '.number_format((float) $remaining, 2, ',', '.').'.'
                );
            }

            $documentNumber = trim((string) ($data['document_number'] ?? ''));
            if ($documentNumber !== '' && $paymentRows->contains(
                fn ($payment) => trim((string) $payment->document_number) === $documentNumber
            )) {
                throw new \RuntimeException('Este documento de recebimento ja foi registrado nesta cobranca.');
            }

            $payment = CustomerReceiptPayment::create([
                'tenant_id' => $lockedReceipt->tenant_id,
                'customer_billing_receipt_id' => $lockedReceipt->id,
                'operation_key' => $operationKey,
                'amount' => round((float) $amount, 2),
                'payment_date' => $paymentDate,
                'payment_method' => $data['payment_method'] ?? null,
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'document_number' => $data['document_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            // ── Atualizar amount_paid ──────────────────────────────────────
            $newPaid = bcadd($paid, $amount, 2);
            $isFull = bccomp($newPaid, $netValue, 2) >= 0;

            $updateData = [
                'amount_paid' => round((float) $newPaid, 2),
                'status' => $isFull
                    ? CustomerReceiptStatus::PAID->value
                    : CustomerReceiptStatus::PARTIALLY_PAID->value,
            ];

            if ($isFull) {
                $updateData['paid_at'] = now();
                $updateData['paid_by'] = Auth::id();
                $updateData['payment_method'] = $data['payment_method'] ?? null;
                $updateData['bank_account_id'] = $data['bank_account_id'] ?? null;
                $updateData['document_number'] = $data['document_number'] ?? null;
                $updateData['payment_notes'] = $data['notes'] ?? null;
            }
            $lockedReceipt->update($updateData);

            $recipientName = $lockedReceipt->recipient_name;
            $projectTitle = $this->projectContext->summary($lockedReceipt);

            // ── Movimento de caixa (entrada proporcional) ──────────────────
            if (! empty($data['bank_account_id'])) {
                $bankAccount = BankAccount::withoutGlobalScopes()
                    ->where('tenant_id', $lockedReceipt->tenant_id)
                    ->lockForUpdate()
                    ->find($data['bank_account_id']);
                if (! $bankAccount) {
                    throw new \RuntimeException('A conta informada nao pertence ao tenant desta cobranca.');
                }

                $currentBankBal = (string) ($bankAccount->current_balance ?? 0);
                $newBankBal = bcadd($currentBankBal, $amount, 8);

                CashMovement::create([
                    'tenant_id' => $lockedReceipt->tenant_id,
                    'type' => CashMovementType::INCOME,
                    'amount' => round((float) $amount, 2),
                    'balance_after' => round((float) $newBankBal, 2),
                    'description' => "Recebimento de cliente — {$recipientName} — {$projectTitle} — {$lockedReceipt->formatted_number}",
                    'movement_date' => $paymentDate,
                    'bank_account_id' => $data['bank_account_id'],
                    'reference_type' => CustomerReceiptPayment::class,
                    'reference_id' => $payment->id,
                    'payment_method' => $data['payment_method'] ?? null,
                    'document_number' => $data['document_number'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => Auth::id(),
                ]);

                $bankAccount->update([
                    'current_balance' => round((float) $newBankBal, 2),
                ]);
            }
        }, 5);

        $receipt->refresh();
    }

    /**
     * @deprecated Use addPayment() com o valor total para manter o histórico.
     */
    public function payReceipt(CustomerBillingReceipt $receipt, array $data): void
    {
        $existingAmount = CustomerReceiptPayment::withoutGlobalScopes()
            ->where('tenant_id', $receipt->tenant_id)
            ->where('operation_key', $data['operation_key'] ?? '')
            ->where('customer_billing_receipt_id', $receipt->id)
            ->value('amount');
        $remaining = (string) ($existingAmount ?? $receipt->remaining_amount);
        $this->addPayment($receipt, array_merge($data, ['amount' => $remaining]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Validação de distribuições
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Verifica se uma lista de IDs de distribuições pode ser vinculada a um
     * novo comprovante de cliente (nao estao vinculadas a outra cobranca).
     *
     * @param  int[]  $deliveryIds
     * @return array{ valid: array<int>, blocked: array<int> }
     */
    public function validateDistributions(array $deliveryIds): array
    {
        $blocked = ProductionDelivery::whereIn('id', $deliveryIds)
            ->whereNotNull('billing_receipt_id')
            ->pluck('id')
            ->values()
            ->all();

        $valid = array_values(array_diff($deliveryIds, $blocked));

        return compact('valid', 'blocked');
    }
}
