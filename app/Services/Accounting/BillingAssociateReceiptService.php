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

    /** Identifica seleções históricas sem vínculo atual, que também impedem nova emissão. */
    public function reservedIds(CustomerBillingReceipt $billing, Collection $rows): array
    {
        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $reserved = [];
        $receipts = AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->where(fn (Builder $query) => $query->whereNull('status')->orWhere('status', '!=', ReceiptStatus::CANCELLED->value))
            ->whereIn('sales_project_id', $rows->pluck('sales_project_id')->unique())
            ->whereIn('associate_id', $rows->pluck('associate_id')->unique())
            ->cursor();
        foreach ($receipts as $receipt) {
            foreach ($receipt->delivery_ids ?? [] as $id) {
                if ($ids->has((int) $id)) {
                    $reserved[(int) $id] = $receipt->formatted_number;
                }
            }
        }

        return $reserved;
    }

    public function unavailableReason(ProductionDelivery $row, array $reserved = []): ?string
    {
        if ($row->associate_receipt_id) {
            return 'Já pertence ao comprovante do membro '.($row->associateReceipt?->formatted_number ?? '#'.$row->associate_receipt_id).'.';
        }
        if (isset($reserved[$row->id])) {
            return 'Consta na seleção salva do comprovante '.$reserved[$row->id].'. Revise o vínculo antes de emitir.';
        }
        if ($row->paid || $row->distribution_billing_id || $row->project_payment_id) {
            return 'Já possui pagamento ou liquidação do membro.';
        }
        if ($row->status !== DeliveryStatus::APPROVED || ! $row->associate_id || ! $row->customer_id
            || ! $row->product_id || (float) $row->quantity <= 0 || (float) $row->unit_price <= 0) {
            return 'Confira aprovação, membro, cliente, produto, quantidade e preço.';
        }

        return null;
    }

    public function editableTargets(CustomerBillingReceipt $billing, Collection $rows, User $actor): Collection
    {
        if (! $actor->can('update_associate::receipt')) {
            return collect();
        }
        $byReceipt = $rows->whereNotNull('associate_receipt_id')->groupBy('associate_receipt_id');

        return AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->whereIn('id', $byReceipt->keys())
            ->withCount('distributions')->get()->filter(fn (AssociateReceipt $receipt) =>
                (int) $receipt->distributions_count === $byReceipt[$receipt->id]->count()
                && $this->selectionMatches($receipt, $byReceipt[$receipt->id]->pluck('id'))
                && $receipt->status !== ReceiptStatus::OBSOLETE && $receipt->canBeOperationallyUpdated()
                && Gate::forUser($actor)->allows('update', $receipt)
            )->groupBy(fn (AssociateReceipt $receipt) => $receipt->sales_project_id.':'.$receipt->associate_id);
    }

    private function selectionMatches(AssociateReceipt $receipt, Collection $liveIds): bool
    {
        return $receipt->delivery_ids !== null
            && collect($receipt->delivery_ids)->map(fn ($id) => (int) $id)->sort()->values()->all()
                === $liveIds->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    /** Processa a seleção por membro e projeto em uma única transação. */
    public function create(CustomerBillingReceipt $billing, array $ids, string $issuedAt, array $targets = [], ?User $actor = null): Collection
    {
        return DB::transaction(function () use ($billing, $ids, $issuedAt, $targets, $actor): Collection {
            $billing = CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
                ->lockForUpdate()->findOrFail($billing->id);
            $ids = collect($ids)->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            if ($ids->isEmpty()) {
                throw new \RuntimeException('Selecione ao menos uma distribuição disponível.');
            }
            $rows = $this->documentDistributions($billing)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($rows->count() !== $ids->count()) {
                throw new \RuntimeException('A seleção do faturamento mudou. Atualize a página e confira novamente.');
            }
            $reserved = $this->reservedIds($billing, $rows);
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
                    $created->push($this->append($billing, $project, $group, (int) $targets[$key], $actor));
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

    private function append(CustomerBillingReceipt $billing, SalesProject $project, Collection $group, int $receiptId, ?User $actor): AssociateReceipt
    {
        $receipt = AssociateReceipt::withoutGlobalScopes()->where('tenant_id', $billing->tenant_id)
            ->where('sales_project_id', $project->id)->where('associate_id', $group->first()->associate_id)
            ->lockForUpdate()->find($receiptId);
        if ($receipt === null || $actor === null) {
            throw new \RuntimeException('Comprovante indisponível para regularização nesta folha.');
        }
        Gate::forUser($actor)->authorize('update', $receipt);
        if ($receipt->status === ReceiptStatus::OBSOLETE || ! $receipt->canBeOperationallyUpdated()) {
            throw new \RuntimeException('O comprovante está bloqueado para regularização.');
        }
        $current = $receipt->distributions()->where('tenant_id', $billing->tenant_id)->orderBy('id')->lockForUpdate()->get();
        $currentIds = $current->pluck('id');
        if ($currentIds->isEmpty() || ! $this->selectionMatches($receipt, $currentIds)
            || $this->documentDistributions($billing)->whereIn('id', $currentIds)->count() !== $currentIds->count()) {
            throw new \RuntimeException('O comprovante contém itens fora desta folha ou vínculos divergentes. Revise pelo fluxo de edição.');
        }
        if ($this->quantityConflicts($billing, $currentIds, lock: true) !== []) {
            throw new \RuntimeException('Os itens do comprovante divergem da folha documental. Revise a conferência antes de atualizar.');
        }

        $receipts = app(AssociateReceiptService::class);
        if ($receipt->status !== ReceiptStatus::DRAFT) {
            $currentTotals = $receipts->computeSnapshot($current, $project);
            foreach (['total_gross', 'total_fees', 'total_net'] as $field) {
                if (bccomp((string) ($receipt->{$field} ?? 0), $currentTotals[$field], 4) !== 0) {
                    throw new \RuntimeException('Os valores atuais dos itens já vinculados divergem do comprovante. Revise pelo fluxo de edição antes de adicionar distribuições.');
                }
            }
        }

        $rows = $current->concat($group);
        $receipt->forceFill(['from_date' => $rows->min('delivery_date'), 'to_date' => $rows->max('delivery_date')])->saveQuietly();
        $receipts->replaceDistributions($receipt, $rows->pluck('id')->all(), $project);

        return $receipt->refresh();
    }
}
