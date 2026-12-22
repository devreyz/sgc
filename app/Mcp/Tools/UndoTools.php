<?php

namespace App\Mcp\Tools;

use App\Mcp\AgentUndoService;
use App\Mcp\McpContext;
use App\Mcp\StagedOperationService;
use App\Models\McpStagedOperation;
use Illuminate\Validation\ValidationException;

final class UndoTools implements McpToolProvider
{
    public function __construct(
        private readonly StagedOperationService $staging,
        private readonly AgentUndoService $undo,
    ) {
        $this->staging->registerHandler('agent_action.undo', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitUndo($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'list_agent_actions',
                'description' => 'Lista ações recentes executadas via agente MCP nesta organização, indicando quais ainda podem ser desfeitas com segurança e o motivo quando bloqueadas.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        'only_undoable' => ['type' => 'boolean'],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_undo_agent_action',
                'description' => 'Prepara o desfazimento (reversão segura) de uma ação concluída por agente MCP, validando invariantes de negócio antes de gravar. Exige confirmação em 2 etapas com commit_staged_operation.',
                'scope' => 'mcp:read',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_operation_id' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 40],
                        'reason' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 255],
                    ],
                    'required' => ['expected_tenant_id', 'target_operation_id', 'reason'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_agent_actions' => [
                'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
                'undo_window_hours' => (int) config('mcp.undo_window_hours', 72),
                'actions' => $this->undo->listRecentActions(
                    $context,
                    (int) ($arguments['limit'] ?? 20),
                    (bool) ($arguments['only_undoable'] ?? false),
                ),
            ],
            'prepare_undo_agent_action' => $this->prepareUndo($context, $arguments),
        };
    }

    private function prepareUndo(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $targetId = (string) $arguments['target_operation_id'];
        $reason = trim((string) $arguments['reason']);

        $query = McpStagedOperation::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('public_id', $targetId);

        if (! $context->isAdmin()) {
            $query->where('user_id', $context->user->id);
        }

        $targetOp = $query->first();
        if (! $targetOp) {
            throw ValidationException::withMessages([
                'target_operation_id' => 'Operação alvo não encontrada ou sem permissão para desfazer nesta organização.',
            ]);
        }

        $check = $this->undo->inspectUndoability($targetOp, $context->isAdmin());
        if (! $check['can_undo']) {
            throw ValidationException::withMessages([
                'target_operation_id' => $check['reason'] ?? 'Esta ação não pode ser desfeita.',
            ]);
        }

        return $this->staging->stage(
            context: $context,
            operationType: 'agent_action.undo',
            payload: [
                'target_operation_id' => (string) $targetOp->public_id,
                'reason' => $reason,
            ],
            preview: [
                'target_operation_id' => (string) $targetOp->public_id,
                'target_operation_type' => (string) $targetOp->operation_type,
                'sales_project_id' => $targetOp->sales_project_id ? (int) $targetOp->sales_project_id : null,
                'action_summary' => $check['action_summary'],
                'affected_ids' => $check['affected_ids'],
                'reason' => $reason,
            ],
            salesProjectId: $targetOp->sales_project_id ? (int) $targetOp->sales_project_id : null,
            reversesOperationId: (string) $targetOp->public_id,
        );
    }

    private function commitUndo(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $targetId = (string) ($payload['target_operation_id'] ?? '');
        $reason = (string) ($payload['reason'] ?? 'Desfeito via agente MCP.');

        $query = McpStagedOperation::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('public_id', $targetId);

        if (! $context->isAdmin()) {
            $query->where('user_id', $context->user->id);
        }

        $targetOp = $query->firstOrFail();

        return $this->undo->executeUndo($targetOp, $context->user, $reason, $context->isAdmin());
    }
}
