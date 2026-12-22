<?php

namespace App\Mcp;

use App\Models\McpStagedOperation;
use App\Services\SecurityAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StagedOperationService
{
    /** @var array<string, callable(McpContext, McpStagedOperation): array<string, mixed>> */
    private array $handlers = [];

    public function __construct(private readonly SecurityAuditService $audit) {}

    /**
     * Register a commit handler for an operation type.
     *
     * @param  callable(McpContext, McpStagedOperation): array<string, mixed>  $handler
     */
    public function registerHandler(string $operationType, callable $handler): void
    {
        $this->handlers[$operationType] = $handler;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    public function stage(
        McpContext $context,
        string $operationType,
        array $payload,
        array $preview,
        ?int $salesProjectId = null,
        ?string $reversesOperationId = null,
    ): array {
        if (! $context->canWrite) {
            throw ValidationException::withMessages([
                'authorization' => 'Esta conexão está autorizada apenas para leitura nesta organização.',
            ]);
        }

        $maxPending = max(5, min(50, (int) config('mcp.max_pending_staged_per_grant', 15)));
        $pendingCount = McpStagedOperation::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('user_id', $context->user->id)
            ->where('mcp_grant_id', $context->grant->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->count();

        if ($pendingCount >= $maxPending) {
            throw ValidationException::withMessages([
                'operation' => "Há {$pendingCount} operações aguardando confirmação nesta conexão. Confirme ou cancele alguma antes de preparar outra.",
            ]);
        }

        $ttlMinutes = max(5, min(60, (int) config('mcp.staged_operation_ttl_minutes', 15)));
        $digest = $this->digest($context->tenant->id, $context->user->id, $salesProjectId, $operationType, $payload);

        $staged = McpStagedOperation::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $context->tenant->id,
            'user_id' => $context->user->id,
            'mcp_grant_id' => $context->grant->id,
            'sales_project_id' => $salesProjectId,
            'operation_type' => $operationType,
            'confirmation_digest' => $digest,
            'payload' => $payload,
            'preview' => $preview,
            'status' => 'pending',
            'expires_at' => now()->addMinutes($ttlMinutes),
            'reverses_operation_id' => $reversesOperationId,
        ]);

        $this->audit->record('mcp_operation_staged', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'operation_id' => $staged->public_id,
                'operation_type' => $operationType,
                'sales_project_id' => $salesProjectId,
            ],
        ]);

        return [
            'status' => 'staged_for_confirmation',
            'situacao' => McpFriendlyFormatter::stagedStatusLabel('staged_for_confirmation'),
            'organization' => [
                'id' => (int) $context->tenant->id,
                'name' => (string) $context->tenant->name,
            ],
            'sales_project_id' => $salesProjectId,
            'operation_id' => $staged->public_id,
            'operation_type' => $operationType,
            'tipo_acao' => McpFriendlyFormatter::operationTypeLabel($operationType),
            'confirmation_digest' => $staged->confirmation_digest,
            'expires_at' => $staged->expires_at->toIso8601String(),
            'preview' => $preview,
            'next_step' => 'Apresente este resumo de forma amigável em português, confirmando o nome da organização e o título do projeto (quando houver). Não exiba IDs internos nem o código de confirmação. Após a confirmação explícita do usuário, conclua a operação usando os parâmetros internos.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPending(McpContext $context): array
    {
        return McpStagedOperation::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('user_id', $context->user->id)
            ->where('mcp_grant_id', $context->grant->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (McpStagedOperation $op): array => [
                'operation_id' => $op->public_id,
                'tipo_acao' => McpFriendlyFormatter::operationTypeLabel($op->operation_type),
                'situacao' => McpFriendlyFormatter::stagedStatusLabel($op->status),
                'sales_project_id' => $op->sales_project_id,
                'confirmation_digest' => $op->confirmation_digest,
                'expires_at' => $op->expires_at?->toIso8601String(),
                'preview' => $op->preview,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function commit(
        McpContext $context,
        string $operationId,
        string $confirmationDigest,
        int $expectedTenantId,
        ?int $expectedProjectId = null,
    ): array {
        if (! $context->canWrite) {
            throw ValidationException::withMessages([
                'authorization' => 'Esta conexão está autorizada apenas para leitura nesta organização.',
            ]);
        }

        if ($expectedTenantId !== (int) $context->tenant->id) {
            throw ValidationException::withMessages([
                'expected_tenant_id' => 'A organização informada não corresponde à organização conectada neste token.',
            ]);
        }

        return DB::transaction(function () use ($context, $operationId, $confirmationDigest, $expectedProjectId): array {
            $staged = McpStagedOperation::query()
                ->where('public_id', $operationId)
                ->where('tenant_id', $context->tenant->id)
                ->where('user_id', $context->user->id)
                ->where('mcp_grant_id', $context->grant->id)
                ->lockForUpdate()
                ->first();

            if (! $staged) {
                throw ValidationException::withMessages([
                    'operation_id' => 'Operação preparada não encontrada para este usuário e organização.',
                ]);
            }

            if ($staged->status !== 'pending') {
                $statusLabel = McpFriendlyFormatter::stagedStatusLabel($staged->status);
                throw ValidationException::withMessages([
                    'operation_id' => "Esta operação já foi finalizada ou cancelada (situação: {$statusLabel}).",
                ]);
            }

            if ($staged->isExpired()) {
                $staged->forceFill(['status' => 'expired'])->save();
                throw ValidationException::withMessages([
                    'operation_id' => 'Esta operação expirou. Prepare os dados novamente antes de confirmar.',
                ]);
            }

            if (! hash_equals($staged->confirmation_digest, $confirmationDigest)) {
                throw ValidationException::withMessages([
                    'confirmation_digest' => 'O código de confirmação não confere com a proposta revisada.',
                ]);
            }

            if ($staged->sales_project_id !== null && (int) $expectedProjectId !== (int) $staged->sales_project_id) {
                throw ValidationException::withMessages([
                    'expected_project_id' => 'Confirme o projeto de venda exato (expected_project_id) antes de gravar esta operação.',
                ]);
            }

            $handler = $this->handlers[$staged->operation_type] ?? null;
            if (! $handler) {
                throw ValidationException::withMessages([
                    'operation_type' => 'Tipo de operação não suportado ou sem permissão nesta conexão.',
                ]);
            }

            $claimed = McpStagedOperation::query()
                ->whereKey($staged->id)
                ->where('status', 'pending')
                ->update(['status' => 'committing']);

            if ($claimed !== 1) {
                throw ValidationException::withMessages([
                    'operation_id' => 'Esta operação já está sendo processada.',
                ]);
            }

            $result = $handler($context, $staged);

            $staged->forceFill([
                'status' => 'committed',
                'result' => $result,
                'committed_at' => now(),
            ])->save();

            $this->audit->record('mcp_operation_committed', 'success', [
                'tenant_id' => $context->tenant->id,
                'actor_user_id' => $context->user->id,
                'context' => [
                    'agent_key' => $context->client->agent_key,
                    'operation_id' => $staged->public_id,
                    'operation_type' => $staged->operation_type,
                    'sales_project_id' => $staged->sales_project_id,
                ],
            ]);

            $publicResult = $result;
            unset($publicResult['previous_state']);

            return [
                'status' => 'committed',
                'situacao' => McpFriendlyFormatter::stagedStatusLabel('committed'),
                'organization' => [
                    'id' => (int) $context->tenant->id,
                    'name' => (string) $context->tenant->name,
                ],
                'sales_project_id' => $staged->sales_project_id,
                'operation_id' => $staged->public_id,
                'tipo_acao' => McpFriendlyFormatter::operationTypeLabel($staged->operation_type),
                'result' => $publicResult,
            ];
        }, 3);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(McpContext $context, string $operationId): array
    {
        $staged = McpStagedOperation::query()
            ->where('public_id', $operationId)
            ->where('tenant_id', $context->tenant->id)
            ->where('user_id', $context->user->id)
            ->where('mcp_grant_id', $context->grant->id)
            ->where('status', 'pending')
            ->first();

        if (! $staged) {
            throw ValidationException::withMessages([
                'operation_id' => 'Operação pendente não encontrada.',
            ]);
        }

        $stagedPath = data_get($staged->payload, 'staged_proof.staged_path');
        if (is_string($stagedPath) && $stagedPath !== '') {
            app(McpFileUploadService::class)->deleteStagedFile($stagedPath);
        }

        $staged->forceFill(['status' => 'cancelled'])->save();

        return [
            'status' => 'cancelled',
            'situacao' => McpFriendlyFormatter::stagedStatusLabel('cancelled'),
            'operation_id' => $staged->public_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function digest(int $tenantId, int $userId, ?int $projectId, string $operationType, array $payload): string
    {
        return hash('sha256', json_encode([
            $tenantId,
            $userId,
            $projectId,
            $operationType,
            $payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
