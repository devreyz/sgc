<?php

namespace App\Mcp\Tools;

use App\Mcp\McpContext;
use App\Mcp\StagedOperationService;

final class BatchCommitTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging) {}

    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'list_staged_operations',
                'description' => 'Lista operações em lote preparadas (pendentes de confirmação) para este usuário e organização.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'commit_staged_operation',
                'description' => 'Executa definitivamente uma operação preparada após confirmação explícita do usuário. Exige operation_id, confirmation_digest, expected_tenant_id e expected_project_id (quando vinculada a projeto).',
                'scope' => 'mcp:read',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'operation_id' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 40],
                        'confirmation_digest' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_project_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'required' => ['operation_id', 'confirmation_digest', 'expected_tenant_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'cancel_staged_operation',
                'description' => 'Cancela uma operação preparada ainda não executada.',
                'scope' => 'mcp:read',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'operation_id' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 40],
                    ],
                    'required' => ['operation_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_staged_operations' => [
                'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
                'operations' => $this->staging->listPending($context),
            ],
            'commit_staged_operation' => $this->staging->commit(
                $context,
                (string) $arguments['operation_id'],
                (string) $arguments['confirmation_digest'],
                (int) $arguments['expected_tenant_id'],
                isset($arguments['expected_project_id']) ? (int) $arguments['expected_project_id'] : null,
            ),
            'cancel_staged_operation' => $this->staging->cancel($context, (string) $arguments['operation_id']),
        };
    }
}
