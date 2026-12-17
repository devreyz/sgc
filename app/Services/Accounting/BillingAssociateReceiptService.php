<?php

namespace App\Services\Accounting;

use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ReceiptStatus;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\CustomerBillingReceipt;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\User;
use App\Services\AssociateReceiptService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BillingAssociateReceiptService
{
    public function distributions(CustomerBillingReceipt $billing): Builder
    {
        return ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $billing->tenant_id)->whereNull('deleted_at')
            ->whereNotNull('parent_delivery_id')
            ->whereIn('sales_project_id', $billing->projectIds())
            ->when($billing->status === CustomerReceiptStatus::DRAFT,
                fn (Builder $query) => $query->whereIn('id', $billing->delivery_ids ?? [])
                    ->where(fn (Builder $link) => $link->whereNull('billing_receipt_id')->orWhere('billing_receipt_id', $billing->id)),
                fn (Builder $query) => $query->where('billing_receipt_id', $billing->id));
    }

    public function documentDistributions(CustomerBillingReceipt $billing): Builder
    {
        $query = $this->distributions($billing)
            ->when($billing->customer_id,
                fn (Builder $rows) => $rows->where('customer_id', $billing->customer_id),
                fn (Builder $rows) => $rows->whereHas('customer', fn (Builder $customers) => $customers
                    ->where('tenant_id', $billing->tenant_id)->where('organization_id', $billing->organization_id)));
        $lineIds = collect($billing->documentLines())->pluck('distribution_ids')->flatten()->filter();
        if ($billing->delivery_ids !== null) {
            $query->whereIn('id', $billing->delivery_ids);
        }
        if ($billing->status !== CustomerReceiptStatus::DRAFT && $lineIds->isNotEmpty()) {
            $query->whereIn('id', $lineIds);
        }

        return $query;
    }

    public function quantityConflicts(CustomerBillingReceipt $billing, Collection $ids, bool $lock = false): array
    {
        if ($billing->status === CustomerReceiptStatus::DRAFT || $ids->isEmpty()) {
            return [];
        }

        $ids = $ids->map(fn ($id) => (int) $id)->flip();
        $lines = collect($billing->documentLines())->filter(fn (array $line) =>
            isset($line['quantity']) && collect($line['distribution_ids'] ?? [])->contains(fn ($id) => $ids->has((int) $id)));
        if ($lines->isEmpty()) {
            return [];
        }

        $lineIds = $lines->pluck('distribution_ids')->flatten()->unique();
        $rows = $this->documentDistributions($billing)->whereIn('id', $lineIds)->orderBy('id')->with('product:id,unit')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->get(['id', 'sales_project_id', 'product_id', 'quantity'])->keyBy('id');
        $conflicts = [];
        foreach ($lines as $line) {
            $lineIds = collect($line['distribution_ids'])->unique();
            $live = $rows->only($lineIds->all());
            $quantity = $live->reduce(fn (string $total, ProductionDelivery $row) => bcadd($total, (string) $row->quantity, 8), '0');
            if ($live->count() !== $lineIds->count() || bccomp($quantity, (string) $line['quantity'], 8) !== 0
                || $live->contains(fn (ProductionDelivery $row) => (int) ($line['product_id'] ?? $row->product_id) !== (int) $row->product_id
                    || (int) ($line['project_id'] ?? $row->sales_project_id) !== (int) $row->sales_project_id
                    || (isset($line['unit']) && strcasecmp(trim($line['unit']), trim($row->product?->unit ?: 'un')) !== 0))) {
                foreach ($lineIds as $id) {
                    $conflicts[(int) $id] = 'A linha documental tem quantidade, unidade, produto ou vínculos divergentes. Revise a folha na conferência.';
                }
            }
        }

        return $conflicts;
    }

    /** Compara referências documentais mesmo quando o vínculo operacional foi alterado. */
    public function documentReservations(CustomerBillingReceipt $billing, Collection $rows, bool $allowCurrentMemberReceipt = false): array
    {
        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->flip();
        if ($ids->isEmpty()) {
            return [];
        }

        $reserved = [];
        $linked = $allowCurrentMemberReceipt ? $rows->pluck('associate_receipt_id', 'id') : collect();
        $memberReceipts = AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->where(fn (Builder $query) => $query->whereNull('status')->orWhere('status', '!=', ReceiptStatus::CANCELLED->value))
            ->whereNotNull('delivery_ids')
            ->cursor(['id', 'delivery_ids']);
        $otherBillings = CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->whereKeyNot($billing->id)
            ->whereIn('status', [CustomerReceiptStatus::PENDING_PAYMENT->value, CustomerReceiptStatus::PARTIALLY_PAID->value, CustomerReceiptStatus::PAID->value])
            ->whereNotNull('delivery_ids')
            ->cursor(['delivery_ids']);
        foreach ([
            'Consta na seleção salva de outro comprovante do membro. Revise o vínculo antes de emitir.' => $memberReceipts,
            'Também consta na seleção salva de outro faturamento emitido. Confira qual folha deve manter a distribuição.' => $otherBillings,
        ] as $reason => $documents) {
            foreach ($documents as $document) {
                foreach ($document->delivery_ids ?? [] as $id) {
                    if ($ids->has((int) $id)
                        && (! ($document instanceof AssociateReceipt) || (int) $linked->get($id) !== (int) $document->id)) {
                        $reserved[(int) $id] ??= $reason;
                    }
                }
            }
        }

        return $reserved;
    }

    public function unavailableReason(ProductionDelivery $row, array $reserved = [], bool $allowCurrentMemberReceipt = false): ?string
    {
        if ($row->associate_receipt_id && ! $allowCurrentMemberReceipt) {
            $receipt = $row->associateReceipt;
            $number = $receipt?->formatted_number ?? '#'.$row->associate_receipt_id;

            if ($receipt === null) {
                return 'Vínculo com o comprovante '.$number.' não localizado. Confira o histórico antes de emitir.';
            }
            if ($receipt->status === ReceiptStatus::CANCELLED) {
                return 'Ainda vinculada ao comprovante cancelado '.$number.'. Revise a liberação do vínculo no documento de origem.';
            }

            return 'Já pertence ao comprovante do membro '.$number.'. Revise o vínculo no documento de origem.';
        }
        if (isset($reserved[$row->id])) {
            return $reserved[$row->id];
        }
        if ($row->paid || $row->distribution_billing_id || $row->project_payment_id) {
            return 'Já possui pagamento ou liquidação do membro.';
        }
        if ($row->status !== DeliveryStatus::APPROVED || ! $row->associate_id || ! $row->customer_id
            || ! $row->product_id || (float) $row->quantity <= 0 || (float) $row->unit_price <= 0) {
            return 'Confira aprovação, membro, cliente, produto, quantidade e preço.';
        }
        $parent = $row->parentDelivery;
        if (! $parent || $parent->parent_delivery_id || $parent->status !== DeliveryStatus::APPROVED
            || (int) $parent->tenant_id !== (int) $row->tenant_id
            || (int) $parent->sales_project_id !== (int) $row->sales_project_id
            || (int) $parent->associate_id !== (int) $row->associate_id
            || (int) $parent->product_id !== (int) $row->product_id) {
            return 'Sem entrega-pai válida. Revise a entrega de origem antes de emitir.';
        }

        return null;
    }

    public function isUnissuedDraft(CustomerBillingReceipt $billing): bool
    {
        if ($billing->status !== CustomerReceiptStatus::DRAFT
            || ($billing->documentLines() !== [] && ! data_get($billing->fee_snapshot, 'draft_preview'))) {
            return false;
        }
        $activityModel = config('activitylog.activity_model', \Spatie\Activitylog\Models\Activity::class);

        return ! $activityModel::forSubject($billing)->whereIn('description', [
            'Faturamento emitido no Portal Contábil',
            'Faturamento reaberto para correção',
        ])->exists();
    }

    public function reusableReceipts(CustomerBillingReceipt $billing, Collection $rows, User $actor): Collection
    {
        if (! $actor->can('update_associate::receipt') || ! $this->isUnissuedDraft($billing)) {
            return collect();
        }
        $groups = $rows->whereNotNull('associate_receipt_id')->groupBy('associate_receipt_id');
        if ($groups->isEmpty()) {
            return collect();
        }
        $reserved = $this->documentReservations($billing, $rows->whereNotNull('associate_receipt_id'), allowCurrentMemberReceipt: true);

        return AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->whereIn('id', $groups->keys())->with('project')
            ->withCount(['distributions' => fn (Builder $query) => $query->withoutGlobalScopes()])
            ->get()->filter(fn (AssociateReceipt $receipt) => (int) $receipt->distributions_count === $groups[$receipt->id]->count()
                && $this->canReuse($receipt, $groups[$receipt->id], $reserved, $actor))
            ->groupBy(fn (AssociateReceipt $receipt) => $receipt->sales_project_id.':'.$receipt->associate_id);
    }

    private function canReuse(AssociateReceipt $receipt, Collection $current, array $reserved, User $actor): bool
    {
        return in_array($receipt->status, [ReceiptStatus::DRAFT, ReceiptStatus::PENDING_PAYMENT], true)
            && $receipt->canBeOperationallyUpdated()
            && Gate::forUser($actor)->allows('update', $receipt)
            && $current->isNotEmpty()
            && $receipt->delivery_ids !== null
            && collect($receipt->delivery_ids)->map(fn ($id) => (int) $id)->sort()->values()->all()
                === $current->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()
            && $current->every(fn (ProductionDelivery $row) => (int) $row->sales_project_id === (int) $receipt->sales_project_id
                && (int) $row->associate_id === (int) $receipt->associate_id
                && $this->unavailableReason($row, $reserved, allowCurrentMemberReceipt: true) === null);
    }

    /** Processa a seleção por membro e projeto em uma única transação. */
    public function create(CustomerBillingReceipt $billing, array $ids, string $issuedAt, array $targets = [], ?User $actor = null): Collection
    {
        return DB::transaction(function () use ($billing, $ids, $issuedAt, $targets, $actor): Collection {
            $billing = CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
                ->lockForUpdate()->findOrFail($billing->id);
            if (array_filter($targets) && (! $actor?->can('update_associate::receipt') || ! $this->isUnissuedDraft($billing))) {
                throw new \RuntimeException('Somente uma folha ainda não emitida pode receber distribuições em um comprovante existente.');
            }
            $ids = collect($ids)->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            if ($ids->isEmpty()) {
                throw new \RuntimeException('Selecione ao menos uma distribuição disponível.');
            }
            $rows = $this->documentDistributions($billing)->whereIn('id', $ids)
                ->with(['parentDelivery', 'associateReceipt.project'])->orderBy('id')->lockForUpdate()->get();
            if ($rows->count() !== $ids->count()) {
                throw new \RuntimeException('A seleção do faturamento mudou. Atualize a página e confira novamente.');
            }
            $reserved = $this->documentReservations($billing, $rows);
            $conflicts = $this->quantityConflicts($billing, $ids, lock: true);
            foreach ($rows as $row) {
                if ($reason = $conflicts[$row->id] ?? $this->unavailableReason($row, $reserved)) {
                    throw new \RuntimeException('Distribuição #'.$row->id.': '.$reason);
                }
            }
            $memberIds = $rows->pluck('associate_id')->unique();
            if (Associate::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)->whereIn('id', $memberIds)->count() !== $memberIds->count()) {
                throw new \RuntimeException('Um dos membros não está disponível nesta organização.');
            }
            $projects = SalesProject::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
                ->whereNull('deleted_at')->whereIn('id', $rows->pluck('sales_project_id')->unique())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $created = collect();
            foreach ($rows->groupBy(fn ($row) => $row->sales_project_id.':'.$row->associate_id) as $key => $group) {
                $project = $projects->get($group->first()->sales_project_id);
                if (! $project) {
                    throw new \RuntimeException('Um dos projetos não está disponível nesta organização.');
                }
                if (! empty($targets[$key])) {
                    $created->push($this->addToDraftReceipt($billing, $project, $group, (int) $targets[$key], $actor));
                    continue;
                }
                $receipt = AssociateReceipt::create([
                    'tenant_id' => $billing->tenant_id,
                    'sales_project_id' => $project->id,
                    'associate_id' => $group->first()->associate_id,
                    'status' => 'draft',
                    ...AssociateReceipt::numberingFor($project, $issuedAt),
                    'issued_at' => $issuedAt,
                    'from_date' => $group->min('delivery_date'),
                    'to_date' => $group->max('delivery_date'),
                    'delivery_ids' => $group->pluck('id')->all(),
                ]);
                app(AssociateReceiptService::class)->freezeReceipt($receipt, $group, $project);
                $created->push($receipt->refresh());
            }

            return $created;
        }, 5);
    }

    private function addToDraftReceipt(CustomerBillingReceipt $billing, SalesProject $project, Collection $group, int $receiptId, User $actor): AssociateReceipt
    {
        $receipt = AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->where('sales_project_id', $project->id)->where('associate_id', $group->first()->associate_id)
            ->lockForUpdate()->find($receiptId);
        $current = $this->documentDistributions($billing)->where('associate_receipt_id', $receiptId)
            ->with('parentDelivery')->orderBy('id')->lockForUpdate()->get();
        $linkedCount = ProductionDelivery::withoutGlobalScopes()->where('associate_receipt_id', $receiptId)->count();
        $reserved = $this->documentReservations($billing, $current, allowCurrentMemberReceipt: true);
        if (! $receipt || $current->count() !== $linkedCount || ! $this->canReuse($receipt, $current, $reserved, $actor)) {
            throw new \RuntimeException('O comprovante selecionado deixou de ser elegível para esta folha. Atualize a página e confira os vínculos.');
        }
        $service = app(AssociateReceiptService::class);
        if ($receipt->status === ReceiptStatus::PENDING_PAYMENT) {
            $totals = $service->computeSnapshot($current, $project);
            foreach (['total_gross', 'total_fees', 'total_net'] as $field) {
                if (bccomp((string) ($receipt->{$field} ?? 0), $totals[$field], 4) !== 0) {
                    throw new \RuntimeException('Os valores dos itens já vinculados divergem do comprovante. Revise o documento antes de acrescentar distribuições.');
                }
            }
        }
        $rows = $current->concat($group);
        $receipt->forceFill(['from_date' => $rows->min('delivery_date'), 'to_date' => $rows->max('delivery_date')])->saveQuietly();
        $service->replaceDistributions($receipt, $rows->pluck('id')->all(), $project);

        return $receipt->refresh();
    }
}
