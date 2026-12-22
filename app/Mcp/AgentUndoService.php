<?php

namespace App\Mcp;

use App\Enums\DeliveryConferenceStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Enums\ServiceOrderStatus;
use App\Models\CustomerBillingReceipt;
use App\Models\DeliveryConferenceSheet;
use App\Models\McpStagedOperation;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\CustomerBillingReceiptService;
use App\Services\DeliveryConferenceSheetService;
use App\Services\SecurityAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AgentUndoService
{
    public function __construct(private readonly SecurityAuditService $audit) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecentActions(McpContext $context, int $limit = 20, bool $onlyUndoable = false): array
    {
        $limit = max(1, min(50, $limit));
        $isAdmin = $context->isAdmin();

        $rows = McpStagedOperation::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('status', 'committed')
            ->where('operation_type', '!=', 'agent_action.undo')
            ->when(! $isAdmin, fn ($q) => $q->where('user_id', $context->user->id))
            ->with(['grant:id,agent_key', 'salesProject:id,title', 'user:id,name'])
            ->orderByDesc('committed_at')
            ->orderByDesc('id')
            ->limit($onlyUndoable ? 60 : $limit)
            ->get();

        $items = [];
        foreach ($rows as $op) {
            $check = $this->inspectUndoability($op, $isAdmin);
            if ($onlyUndoable && ! $check['can_undo']) {
                continue;
            }

            $situacao = $op->isUndone()
                ? 'Já desfeita'
                : ($check['can_undo'] ? 'Pode ser desfeita' : 'Não pode ser desfeita');

            $items[] = array_filter([
                'operation_id' => (string) $op->public_id,
                'tipo_acao' => McpFriendlyFormatter::operationTypeLabel((string) $op->operation_type),
                'sales_project_title' => $op->salesProject?->title,
                'agente' => McpFriendlyFormatter::agentLabel($op->grant?->agent_key),
                'executada_em' => $op->committed_at?->toIso8601String(),
                'situacao' => $situacao,
                'desfeita_em' => $op->undone_at?->toIso8601String(),
                'motivo_desfazimento' => $op->undo_reason,
                'can_undo' => $check['can_undo'],
                'motivo_bloqueio' => $check['reason'],
                'resumo_acao' => $check['action_summary'],
            ], fn (mixed $v): bool => $v !== null && $v !== '');

            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /**
     * @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>}
     */
    public function inspectUndoability(McpStagedOperation $op, bool $isAdmin = false): array
    {
        if ($op->operation_type === 'agent_action.undo') {
            return $this->blocked('Uma operação de desfazer não pode ser desfeita novamente.');
        }

        if ($op->status !== 'committed') {
            $statusLabel = McpFriendlyFormatter::stagedStatusLabel($op->status);

            return $this->blocked("Esta operação não está concluída (situação: {$statusLabel}).");
        }

        if ($op->isUndone()) {
            return $this->blocked('Esta ação já foi desfeita.');
        }

        if (! $isAdmin) {
            $windowHours = max(1, (int) config('mcp.undo_window_hours', 72));
            if ($op->committed_at && $op->committed_at->lt(now()->subHours($windowHours))) {
                return $this->blocked("Prazo para desfazer por agente expirado ({$windowHours}h). Peça a um administrador da organização.");
            }
        }

        $tenantId = (int) $op->tenant_id;
        $payload = (array) ($op->payload ?? []);
        $result = (array) ($op->result ?? []);

        return match ($op->operation_type) {
            'delivery.batch_create' => $this->inspectDeliveryBatchCreate($tenantId, $result),
            'delivery.batch_approve' => $this->inspectDeliveryBatchApprove($tenantId, $result),
            'delivery.batch_reject' => $this->inspectDeliveryBatchReject($tenantId, $result),
            'distribution.batch_create' => $this->inspectDistributionBatchCreate($tenantId, $result),
            'accounting.billing_create' => $this->inspectBillingCreate($tenantId, $result),
            'conference.sheet_action' => $this->inspectConferenceAction($tenantId, $payload, $result),
            'sales_project.upsert' => $this->inspectProjectUpsert($tenantId, $payload, $result),
            'service_order.action' => $this->inspectServiceOrderAction($tenantId, $payload, $result),
            default => $this->blocked('Este tipo de ação não suporta reversão automática.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function executeUndo(McpStagedOperation $targetOp, User $actor, string $reason, bool $isAdmin = false): array
    {
        $cleanReason = Str::limit(trim($reason), 255, '');
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Informe um motivo com ao menos 5 caracteres para desfazer a ação.',
            ]);
        }

        return DB::transaction(function () use ($targetOp, $actor, $cleanReason, $isAdmin): array {
            $locked = McpStagedOperation::query()
                ->where('tenant_id', $targetOp->tenant_id)
                ->whereKey($targetOp->id)
                ->lockForUpdate()
                ->firstOrFail();

            $check = $this->inspectUndoability($locked, $isAdmin);
            if (! $check['can_undo']) {
                throw ValidationException::withMessages([
                    'target_operation_id' => $check['reason'] ?? 'Esta ação não pode ser desfeita com segurança.',
                ]);
            }

            $tenantId = (int) $locked->tenant_id;
            $payload = (array) ($locked->payload ?? []);
            $result = (array) ($locked->result ?? []);

            $undoResult = match ($locked->operation_type) {
                'delivery.batch_create' => $this->undoDeliveryBatchCreate($tenantId, $result),
                'delivery.batch_approve' => $this->undoDeliveryBatchApprove($tenantId, $check['affected_ids']),
                'delivery.batch_reject' => $this->undoDeliveryBatchReject($tenantId, $check['affected_ids']),
                'distribution.batch_create' => $this->undoDistributionBatchCreate($tenantId, $check['affected_ids']),
                'accounting.billing_create' => $this->undoBillingCreate($tenantId, $result),
                'conference.sheet_action' => $this->undoConferenceAction($tenantId, $payload, $result, $cleanReason, $actor),
                'sales_project.upsert' => $this->undoProjectUpsert($tenantId, $payload, $result),
                'service_order.action' => $this->undoServiceOrderAction($tenantId, $result),
                default => throw ValidationException::withMessages(['target_operation_id' => 'Tipo de operação não reversível.']),
            };

            $locked->forceFill([
                'undo_status' => 'undone',
                'undone_at' => now(),
                'undone_by' => $actor->id,
                'undo_reason' => $cleanReason,
                'undo_result' => $undoResult,
            ])->save();

            $this->audit->record('mcp_operation_undone', 'success', [
                'tenant_id' => $tenantId,
                'actor_user_id' => $actor->id,
                'context' => [
                    'target_operation_id' => $locked->public_id,
                    'operation_type' => $locked->operation_type,
                    'sales_project_id' => $locked->sales_project_id,
                    'reason' => $cleanReason,
                    'summary' => $check['action_summary'],
                ],
            ]);

            return [
                'target_operation_id' => (string) $locked->public_id,
                'tipo_acao' => McpFriendlyFormatter::operationTypeLabel((string) $locked->operation_type),
                'situacao' => 'Desfeita com sucesso',
                'resumo' => $check['action_summary'],
                'details' => $undoResult,
            ];
        }, 3);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectDeliveryBatchCreate(int $tenantId, array $result): array
    {
        $createdIds = array_values(array_unique(array_filter(array_map('intval', (array) ($result['created_delivery_ids'] ?? [])))));
        $updatedEntries = array_values(array_filter((array) ($result['updated_deliveries'] ?? []), 'is_array'));
        $createdDistIds = array_values(array_unique(array_filter(array_map('intval', (array) ($result['created_distribution_ids'] ?? [])))));

        // Legacy fallback when committed before daily grouping metadata existed.
        if (! array_key_exists('created_delivery_ids', $result) && ! array_key_exists('updated_deliveries', $result)) {
            $createdIds = collect($result['deliveries'] ?? [])->pluck('delivery_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        }

        if ($createdIds === [] && $updatedEntries === [] && $createdDistIds === []) {
            return $this->blocked('Nenhuma entrega registrada encontrada para desfazer.');
        }

        // First validate any distributions created together with the batch.
        if ($createdDistIds !== []) {
            $distCheck = $this->inspectDistributionBatchCreate($tenantId, ['created_distribution_ids' => $createdDistIds]);
            if (! $distCheck['can_undo']) {
                return $distCheck;
            }
        }

        if ($createdIds !== []) {
            $deliveries = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->whereIn('id', $createdIds)
                ->get();

            if ($deliveries->count() !== count($createdIds)) {
                return $this->blocked('Uma ou mais entregas do lote já foram removidas.');
            }

            foreach ($deliveries as $delivery) {
                if ($delivery->trashed() || $delivery->status === DeliveryStatus::CANCELLED) {
                    return $this->blocked("A entrega #{$delivery->id} já está cancelada ou excluída.");
                }
                if ($delivery->paid) {
                    return $this->blocked("A entrega #{$delivery->id} já foi marcada como paga.");
                }
                if ($delivery->associate_receipt_id !== null) {
                    return $this->blocked("A entrega #{$delivery->id} já está vinculada a um comprovante de associado.");
                }
                $hasExternalChildren = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('parent_delivery_id', $delivery->id)
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                    ->when($createdDistIds !== [], fn ($q) => $q->whereNotIn('id', $createdDistIds))
                    ->exists();
                if ($hasExternalChildren) {
                    return $this->blocked("A entrega #{$delivery->id} já possui outras distribuições ativas. Desfaça essas distribuições primeiro.");
                }
            }
        }

        $hasAdjustmentsTable = Schema::hasTable('production_delivery_quantity_adjustments');
        foreach ($updatedEntries as $entry) {
            $deliveryId = (int) ($entry['delivery_id'] ?? 0);
            $addedQty = number_format((float) ($entry['added_quantity'] ?? 0), 4, '.', '');
            if ($deliveryId <= 0 || bccomp($addedQty, '0', 4) <= 0) {
                return $this->blocked('Registro de atualização diária inválido para reversão.');
            }

            $delivery = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->find($deliveryId);

            if (! $delivery || $delivery->trashed() || $delivery->status === DeliveryStatus::CANCELLED) {
                return $this->blocked("A entrega agrupada #{$deliveryId} não está mais ativa.");
            }
            if ($delivery->paid || $delivery->associate_receipt_id !== null) {
                return $this->blocked("A entrega agrupada #{$deliveryId} já possui pagamento ou comprovante vinculado.");
            }
            if ($hasAdjustmentsTable && $delivery->quantityAdjustments()->exists()) {
                return $this->blocked("A entrega #{$deliveryId} possui histórico de ajuste/devolução e não pode ser revertida automaticamente.");
            }

            $remainingDistQty = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('parent_delivery_id', $deliveryId)
                ->whereNull('deleted_at')
                ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                ->when($createdDistIds !== [], fn ($q) => $q->whereNotIn('id', $createdDistIds))
                ->pluck('quantity')
                ->reduce(fn (string $sum, $q) => bcadd($sum, (string) $q, 4), '0');

            $revertedQty = bcsub((string) $delivery->quantity, $addedQty, 4);
            if (bccomp($revertedQty, '0', 4) <= 0 || bccomp($revertedQty, $remainingDistQty, 4) < 0) {
                return $this->blocked("Não é possível subtrair a quantidade somada da entrega #{$deliveryId}, pois parte dela já foi usada em outras distribuições.");
            }
        }

        $parts = [];
        if ($createdIds !== []) {
            $parts[] = 'cancelar e remover '.count($createdIds).' entrega(s) criada(s)';
        }
        if ($updatedEntries !== []) {
            $parts[] = 'reverter a soma em '.count($updatedEntries).' entrega(s) diária(s) existente(s)';
        }
        if ($createdDistIds !== []) {
            $parts[] = 'cancelar '.count($createdDistIds).' distribuição(ões) automática(s)';
        }

        $allIds = array_values(array_unique(array_merge(
            $createdIds,
            array_map(fn (array $e) => (int) $e['delivery_id'], $updatedEntries),
        )));

        return $this->allowed('Reverter operação: '.implode(', ', $parts).'.', $allIds);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectDeliveryBatchApprove(int $tenantId, array $result): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($result['approved_delivery_ids'] ?? [])))));
        if ($ids === []) {
            return $this->blocked('Nenhuma entrega aprovada registrada para reverter.');
        }

        $deliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->whereIn('id', $ids)
            ->get();

        if ($deliveries->count() !== count($ids)) {
            return $this->blocked('Uma ou mais entregas não existem mais.');
        }

        foreach ($deliveries as $delivery) {
            if ($delivery->status !== DeliveryStatus::APPROVED) {
                return $this->blocked("A entrega #{$delivery->id} não está mais com status aprovado.");
            }
            if ($delivery->paid || $delivery->associate_receipt_id !== null) {
                return $this->blocked("A entrega #{$delivery->id} já possui vínculo financeiro ou comprovante.");
            }
            $hasChildren = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('parent_delivery_id', $delivery->id)
                ->whereNull('deleted_at')
                ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                ->exists();
            if ($hasChildren) {
                return $this->blocked("A entrega #{$delivery->id} já possui distribuições ativas.");
            }
        }

        return $this->allowed('Reverter '.count($ids).' entrega(s) aprovada(s) para pendente.', $ids);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectDeliveryBatchReject(int $tenantId, array $result): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($result['rejected_delivery_ids'] ?? [])))));
        if ($ids === []) {
            return $this->blocked('Nenhuma entrega rejeitada registrada para reverter.');
        }

        $deliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->whereIn('id', $ids)
            ->get();

        if ($deliveries->count() !== count($ids)) {
            return $this->blocked('Uma ou mais entregas não existem mais.');
        }

        foreach ($deliveries as $delivery) {
            if ($delivery->status !== DeliveryStatus::REJECTED) {
                return $this->blocked("A entrega #{$delivery->id} não está mais com status rejeitado.");
            }
        }

        return $this->allowed('Reverter '.count($ids).' entrega(s) rejeitada(s) para pendente.', $ids);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectDistributionBatchCreate(int $tenantId, array $result): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($result['created_distribution_ids'] ?? [])))));
        if ($ids === []) {
            return $this->blocked('Nenhuma distribuição registrada para desfazer.');
        }

        $distributions = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereIn('id', $ids)
            ->get();

        if ($distributions->count() !== count($ids)) {
            return $this->blocked('Uma ou mais distribuições já foram removidas.');
        }

        foreach ($distributions as $dist) {
            if ($dist->status === DeliveryStatus::CANCELLED) {
                return $this->blocked("A distribuição #{$dist->id} já está cancelada.");
            }
            if ($dist->paid || $dist->billing_receipt_id !== null || ($dist->billing_status?->value ?? $dist->billing_status) === 'billed') {
                return $this->blocked("A distribuição #{$dist->id} já está faturada ou paga. Descarte o faturamento em rascunho antes de desfazer.");
            }
            if ($dist->associate_receipt_id !== null) {
                return $this->blocked("A distribuição #{$dist->id} está vinculada a um comprovante de associado.");
            }
        }

        if (Schema::hasTable('delivery_conference_sheet_items') && Schema::hasTable('delivery_conference_sheets')) {
            $inActiveSheet = DB::table('delivery_conference_sheet_items as items')
                ->join('delivery_conference_sheets as sheets', 'sheets.id', '=', 'items.delivery_conference_sheet_id')
                ->where('sheets.tenant_id', $tenantId)
                ->whereIn('items.distribution_id', $ids)
                ->whereNotIn('sheets.status', [
                    DeliveryConferenceStatus::CANCELLED->value,
                    DeliveryConferenceStatus::REJECTED->value,
                    DeliveryConferenceStatus::SUPERSEDED->value,
                ])
                ->exists();
            if ($inActiveSheet) {
                return $this->blocked('Uma ou mais distribuições estão em uma folha de conferência ativa. Cancele a folha primeiro.');
            }
        }

        return $this->allowed('Cancelar e remover '.count($ids).' distribuição(ões) criada(s), devolvendo o saldo à entrega original.', $ids);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectBillingCreate(int $tenantId, array $result): array
    {
        $receiptId = (int) ($result['receipt_id'] ?? 0);
        if ($receiptId <= 0) {
            return $this->blocked('Faturamento não identificado no resultado da operação.');
        }

        $receipt = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->find($receiptId);

        if (! $receipt) {
            return $this->blocked("O faturamento #{$receiptId} não existe mais.");
        }
        if (! $receipt->isEditable()) {
            $statusLabel = McpFriendlyFormatter::receiptStatusLabel($receipt->status?->value);

            return $this->blocked("O faturamento #{$receiptId} não está mais em rascunho (situação: {$statusLabel}).");
        }
        if ((float) ($receipt->amount_paid ?? 0) > 0) {
            return $this->blocked("O faturamento #{$receiptId} já possui valores recebidos.");
        }

        return $this->allowed("Descartar rascunho de faturamento #{$receiptId} e liberar suas distribuições.", [$receiptId]);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectConferenceAction(int $tenantId, array $payload, array $result): array
    {
        $action = (string) ($payload['action'] ?? '');
        if ($action === 'prepare_billing') {
            return $this->inspectBillingCreate($tenantId, $result);
        }

        if (! in_array($action, ['create_draft', 'issue'], true)) {
            return $this->blocked("Ação de conferência '{$action}' não suporta reversão automática.");
        }

        $sheetId = (int) ($result['sheet_id'] ?? 0);
        if ($sheetId <= 0) {
            return $this->blocked('Folha de conferência não identificada.');
        }

        $sheet = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->find($sheetId);

        if (! $sheet) {
            return $this->blocked("Folha de conferência #{$sheetId} não encontrada.");
        }

        if (! in_array($sheet->status, [DeliveryConferenceStatus::DRAFT, DeliveryConferenceStatus::ISSUED], true)) {
            $statusLabel = McpFriendlyFormatter::conferenceStatusLabel($sheet->status?->value);

            return $this->blocked("A folha #{$sheetId} não pode mais ser cancelada (situação: {$statusLabel}).");
        }

        return $this->allowed("Cancelar folha de conferência #{$sheetId}.", [$sheetId]);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectProjectUpsert(int $tenantId, array $payload, array $result): array
    {
        $projectId = (int) ($result['sales_project_id'] ?? 0);
        if ($projectId <= 0) {
            return $this->blocked('Projeto de venda não identificado.');
        }

        $project = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->find($projectId);

        if (! $project) {
            return $this->blocked("O projeto #{$projectId} já foi excluído.");
        }

        $isCreate = ($result['mode'] ?? null) === 'create' || empty($payload['sales_project_id']);
        if ($isCreate) {
            if ($project->status !== ProjectStatus::DRAFT) {
                $statusLabel = McpFriendlyFormatter::projectStatusLabel($project->status?->value);

                return $this->blocked("Apenas projetos recém-criados em rascunho podem ser desfeitos (situação atual: {$statusLabel}).");
            }
            $hasDeliveries = ProductionDelivery::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('sales_project_id', $projectId)->whereNull('deleted_at')->exists();
            $hasBillings = Schema::hasTable('customer_billing_receipts') && CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('sales_project_id', $projectId)->exists();
            $hasSheets = Schema::hasTable('delivery_conference_sheets') && DeliveryConferenceSheet::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('sales_project_id', $projectId)->exists();
            if ($hasDeliveries || $hasBillings || $hasSheets) {
                return $this->blocked('O projeto já possui entregas, folhas de conferência ou faturamentos vinculados.');
            }

            return $this->allowed("Excluir projeto de venda em rascunho \"{$project->title}\" (#{$projectId}).", [$projectId]);
        }

        if (! is_array($result['previous_state'] ?? null)) {
            return $this->blocked('Esta atualização antiga não possui snapshot do estado anterior para restaurar.');
        }

        return $this->allowed("Restaurar dados anteriores do projeto \"{$project->title}\" (#{$projectId}).", [$projectId]);
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function inspectServiceOrderAction(int $tenantId, array $payload, array $result): array
    {
        $action = (string) ($payload['action'] ?? '');
        if ($action !== 'create') {
            return $this->blocked("Transição de ordem de serviço '{$action}' não suporta reversão automática.");
        }

        $orderId = (int) ($result['service_order_id'] ?? 0);
        if ($orderId <= 0) {
            return $this->blocked('Ordem de serviço não identificada.');
        }

        $order = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with('execution')
            ->find($orderId);

        if (! $order) {
            return $this->blocked("Ordem de serviço #{$orderId} já foi removida.");
        }

        if ($order->operational_status !== 'scheduled' || ($order->execution && $order->execution->status !== 'draft')) {
            return $this->blocked("A ordem {$order->number} já foi iniciada ou finalizada e não pode ser desfeita automaticamente.");
        }

        return $this->allowed("Cancelar e remover a ordem de serviço agendada {$order->number}.", [$orderId]);
    }

    /** @return array<string, mixed> */
    private function undoDeliveryBatchCreate(int $tenantId, array $result): array
    {
        $createdIds = array_values(array_unique(array_filter(array_map('intval', (array) ($result['created_delivery_ids'] ?? [])))));
        $updatedEntries = array_values(array_filter((array) ($result['updated_deliveries'] ?? []), 'is_array'));
        $createdDistIds = array_values(array_unique(array_filter(array_map('intval', (array) ($result['created_distribution_ids'] ?? [])))));

        if (! array_key_exists('created_delivery_ids', $result) && ! array_key_exists('updated_deliveries', $result)) {
            $createdIds = collect($result['deliveries'] ?? [])->pluck('delivery_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        }

        // 1. Cancel and soft-delete distributions created by this batch first.
        $cancelledDistIds = [];
        if ($createdDistIds !== []) {
            $distModels = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNotNull('parent_delivery_id')
                ->whereIn('id', $createdDistIds)
                ->lockForUpdate()
                ->get();

            foreach ($distModels as $dist) {
                $dist->forceFill(['status' => DeliveryStatus::CANCELLED])->save();
                $dist->delete();
                $cancelledDistIds[] = (int) $dist->id;
            }
        }

        // 2. Subtract added quantities from merged daily deliveries.
        $revertedUpdated = [];
        foreach ($updatedEntries as $entry) {
            $deliveryId = (int) ($entry['delivery_id'] ?? 0);
            $addedQty = number_format((float) ($entry['added_quantity'] ?? 0), 4, '.', '');
            $delivery = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->lockForUpdate()
                ->findOrFail($deliveryId);

            $revertedQty = bcsub((string) $delivery->quantity, $addedQty, 4);
            $updates = ['quantity' => $revertedQty];

            if (! empty($entry['was_auto_approved'])) {
                $stillHasChildren = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('parent_delivery_id', $deliveryId)
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                    ->exists();
                if (! $stillHasChildren) {
                    $updates['status'] = DeliveryStatus::PENDING;
                    $updates['approved_by'] = null;
                    $updates['approved_at'] = null;
                }
            }

            $delivery->forceFill($updates)->save();
            $revertedUpdated[] = [
                'delivery_id' => $deliveryId,
                'restored_quantity' => (float) $revertedQty,
            ];
        }

        // 3. Cancel and soft-delete newly created parent deliveries.
        $cancelledDeliveryIds = [];
        if ($createdIds !== []) {
            $models = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $createdIds)
                ->lockForUpdate()
                ->get();

            foreach ($models as $delivery) {
                $delivery->forceFill(['status' => DeliveryStatus::CANCELLED])->save();
                $delivery->delete();
                $cancelledDeliveryIds[] = (int) $delivery->id;
            }
        }

        return [
            'cancelled_delivery_ids' => $cancelledDeliveryIds,
            'reverted_updated_deliveries' => $revertedUpdated,
            'cancelled_distribution_ids' => $cancelledDistIds,
            'count' => count($cancelledDeliveryIds) + count($revertedUpdated),
        ];
    }

    /** @return array<string, mixed> */
    private function undoDeliveryBatchApprove(int $tenantId, array $ids): array
    {
        $updated = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $ids)
            ->update([
                'status' => DeliveryStatus::PENDING->value,
                'approved_by' => null,
                'approved_at' => null,
            ]);

        return ['reverted_delivery_ids' => $ids, 'count' => $updated];
    }

    /** @return array<string, mixed> */
    private function undoDeliveryBatchReject(int $tenantId, array $ids): array
    {
        $updated = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $ids)
            ->update(['status' => DeliveryStatus::PENDING->value]);

        return ['reverted_delivery_ids' => $ids, 'count' => $updated];
    }

    /** @return array<string, mixed> */
    private function undoDistributionBatchCreate(int $tenantId, array $ids): array
    {
        $models = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get();

        foreach ($models as $dist) {
            $dist->forceFill(['status' => DeliveryStatus::CANCELLED])->save();
            $dist->delete();
        }

        return ['cancelled_distribution_ids' => $ids, 'count' => count($ids)];
    }

    /** @return array<string, mixed> */
    private function undoBillingCreate(int $tenantId, array $result): array
    {
        $receiptId = (int) $result['receipt_id'];
        $receipt = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($receiptId);

        app(CustomerBillingReceiptService::class)->discardDraftReceipt($receipt);

        return ['discarded_receipt_id' => $receiptId];
    }

    /** @return array<string, mixed> */
    private function undoConferenceAction(int $tenantId, array $payload, array $result, string $reason, User $actor): array
    {
        if (($payload['action'] ?? '') === 'prepare_billing') {
            return $this->undoBillingCreate($tenantId, $result);
        }

        $sheetId = (int) $result['sheet_id'];
        $sheet = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($sheetId);

        app(DeliveryConferenceSheetService::class)->cancel($sheet, $reason, $actor);

        return ['cancelled_sheet_id' => $sheetId];
    }

    /** @return array<string, mixed> */
    private function undoProjectUpsert(int $tenantId, array $payload, array $result): array
    {
        $projectId = (int) $result['sales_project_id'];
        $project = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->findOrFail($projectId);

        $isCreate = ($result['mode'] ?? null) === 'create' || empty($payload['sales_project_id']);
        if ($isCreate) {
            $project->delete();

            return ['deleted_sales_project_id' => $projectId];
        }

        $previous = (array) $result['previous_state'];
        $project->fill($previous);
        $project->save();

        return ['restored_sales_project_id' => $projectId, 'restored_fields' => array_keys($previous)];
    }

    /** @return array<string, mixed> */
    private function undoServiceOrderAction(int $tenantId, array $result): array
    {
        $orderId = (int) $result['service_order_id'];
        $order = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with('execution')
            ->lockForUpdate()
            ->findOrFail($orderId);

        if ($order->execution) {
            $order->execution->forceFill(['status' => 'cancelled'])->save();
        }
        $order->forceFill([
            'status' => ServiceOrderStatus::CANCELLED,
            'operational_status' => 'cancelled',
        ])->save();
        $order->delete();

        return ['cancelled_service_order_id' => $orderId, 'number' => $order->number];
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function allowed(string $summary, array $ids): array
    {
        return ['can_undo' => true, 'reason' => null, 'action_summary' => $summary, 'affected_ids' => $ids];
    }

    /** @return array{can_undo: bool, reason: ?string, action_summary: string, affected_ids: list<int>} */
    private function blocked(string $reason): array
    {
        return ['can_undo' => false, 'reason' => $reason, 'action_summary' => '', 'affected_ids' => []];
    }
}
