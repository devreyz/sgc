<?php

namespace App\Mcp\Tools;

use App\Enums\DeliveryConferenceGroupingMode;
use App\Enums\DeliveryConferenceStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\DeliveryConferenceSheet;
use App\Models\McpStagedOperation;
use App\Services\DeliveryConferenceSheetService;
use Illuminate\Validation\ValidationException;

final class ConferenceTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('conference.sheet_action', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitAction($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'list_conference_sheets',
                'description' => 'Lista folhas de conferência de entregas da organização com filtros de projeto, status, cliente/organização e período, verificando se o snapshot continua válido.',
                'scope' => 'mcp:conferences',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => array_map(fn (DeliveryConferenceStatus $s) => $s->value, DeliveryConferenceStatus::cases())],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_conference_sheet',
                'description' => 'Prepara ações em folhas de conferência de entregas: criar rascunho (create_draft), emitir (issue), registrar revisão (review) ou gerar rascunho de faturamento (prepare_billing). Exige expected_tenant_id e sales_project_id.',
                'scope' => 'mcp:conferences',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'action' => ['type' => 'string', 'enum' => ['create_draft', 'issue', 'review', 'prepare_billing']],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'period_start' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'period_end' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'grouping_mode' => ['type' => 'string', 'enum' => array_map(fn (DeliveryConferenceGroupingMode $m) => $m->value, DeliveryConferenceGroupingMode::cases())],
                        'distribution_ids' => ['type' => 'array', 'maxItems' => 500, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'sheet_id' => ['type' => 'integer', 'minimum' => 1],
                        'sheet_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'decision' => ['type' => 'string', 'enum' => ['approved', 'correction_requested', 'rejected']],
                        'review_note' => ['type' => 'string', 'maxLength' => 500],
                    ],
                    'required' => ['expected_tenant_id', 'sales_project_id', 'action'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_conference_sheets' => $this->listSheets($context, $arguments),
            'prepare_conference_sheet' => $this->prepareAction($context, $arguments),
        };
    }

    private function listSheets(McpContext $context, array $arguments): array
    {
        $service = app(DeliveryConferenceSheetService::class);
        $sheets = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->when(isset($arguments['sales_project_id']), fn ($q) => $q->where('sales_project_id', (int) $arguments['sales_project_id']))
            ->when(isset($arguments['status']), fn ($q) => $q->where('status', $arguments['status']))
            ->when(isset($arguments['customer_id']), fn ($q) => $q->where('customer_id', (int) $arguments['customer_id']))
            ->when(isset($arguments['organization_id']), fn ($q) => $q->where('organization_id', (int) $arguments['organization_id']))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('period_start', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('period_end', '<=', $arguments['date_to']))
            ->with(['project:id,title', 'customer:id,name,trade_name', 'organization:id,name,short_name'])
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'count' => $sheets->count(),
            'sheets' => $sheets->map(fn (DeliveryConferenceSheet $s): array => [
                'sheet_id' => (int) $s->id,
                'number' => $s->number,
                'sales_project_id' => (int) $s->sales_project_id,
                'sales_project_title' => $s->project?->title,
                'recipient' => $s->organization?->short_name ?: $s->organization?->name ?: $s->customer?->trade_name ?: $s->customer?->name,
                'period_start' => $s->period_start?->format('Y-m-d'),
                'period_end' => $s->period_end?->format('Y-m-d'),
                'agrupamento' => McpFriendlyFormatter::conferenceGroupingLabel($s->grouping_mode?->value),
                'situacao' => McpFriendlyFormatter::conferenceStatusLabel($s->status?->value),
                'revision' => (int) $s->revision,
                'validade' => $s->snapshot_hash
                    ? ($service->isCurrentlyValid($s) ? 'Atualizada' : 'Desatualizada (revise antes de seguir)')
                    : 'Ainda não emitida',
            ])->all(),
        ];
    }

    private function prepareAction(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $service = app(DeliveryConferenceSheetService::class);
        $action = (string) $arguments['action'];

        $preview = [
            'acao' => McpFriendlyFormatter::conferenceActionLabel($action),
            'project_title' => (string) $project->title,
        ];

        if ($action === 'create_draft') {
            $customerId = isset($arguments['customer_id']) ? (int) $arguments['customer_id'] : null;
            $orgId = isset($arguments['organization_id']) ? (int) $arguments['organization_id'] : null;
            $service->assertRecipient($project, $customerId, $orgId);

            if (empty($arguments['period_start']) || empty($arguments['period_end'])) {
                throw ValidationException::withMessages(['period_start' => 'Informe period_start e period_end para criar a folha.']);
            }
            $eligibleCount = $service->eligibleQuery($project, $customerId, $orgId, $arguments['period_start'], $arguments['period_end'])
                ->when(! empty($arguments['distribution_ids']), fn ($q) => $q->whereIn('id', $arguments['distribution_ids']))
                ->count();

            if ($eligibleCount === 0) {
                throw ValidationException::withMessages(['period_start' => 'Nenhuma distribuição aprovada encontrada para esse destinatário e período.']);
            }

            $grouping = $arguments['grouping_mode'] ?? ($orgId ? 'organization_detailed' : 'customer');
            $preview += [
                'period_start' => $arguments['period_start'],
                'period_end' => $arguments['period_end'],
                'agrupamento' => McpFriendlyFormatter::conferenceGroupingLabel($grouping),
                'distribution_count' => $eligibleCount,
            ];
            $arguments['grouping_mode'] = $grouping;
        } elseif ($action === 'issue' || $action === 'review') {
            $sheet = DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->findOrFail((int) ($arguments['sheet_id'] ?? 0));

            $preview += [
                'number' => $sheet->number,
                'situacao_atual' => McpFriendlyFormatter::conferenceStatusLabel($sheet->status?->value),
            ];
            if ($action === 'review') {
                if (empty($arguments['decision'])) {
                    throw ValidationException::withMessages(['decision' => 'Informe a decisão da revisão (aprovada, correção necessária ou rejeitada).']);
                }
                $preview['decisao'] = McpFriendlyFormatter::conferenceStatusLabel((string) $arguments['decision']);
                $preview['observacao_revisao'] = $arguments['review_note'] ?? null;
            }
        } elseif ($action === 'prepare_billing') {
            $sheetIds = array_values(array_unique(array_map('intval', $arguments['sheet_ids'] ?? [])));
            if ($sheetIds === []) {
                throw ValidationException::withMessages(['sheet_ids' => 'Informe os IDs das folhas aprovadas.']);
            }
            $sheets = DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->whereIn('id', $sheetIds)
                ->get();
            if ($sheets->count() !== count($sheetIds)) {
                throw ValidationException::withMessages(['sheet_ids' => 'Uma ou mais folhas não foram encontradas neste projeto.']);
            }
            $preview['sheet_ids'] = $sheetIds;
            $preview['sheet_numbers'] = $sheets->pluck('number')->all();
        }

        $payload = array_diff_key($arguments, array_flip(['expected_tenant_id']));

        return $this->staging->stage($context, 'conference.sheet_action', $payload, $preview, (int) $project->id);
    }

    private function commitAction(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $project = McpLookup::project($context, (int) $payload['sales_project_id']);
        $service = app(DeliveryConferenceSheetService::class);
        $action = (string) $payload['action'];

        if ($action === 'create_draft') {
            $sheet = $service->createDraft($project, $payload, $context->user);

            return [
                'sheet_id' => (int) $sheet->id,
                'situacao' => McpFriendlyFormatter::conferenceStatusLabel($sheet->status?->value),
                'distribution_count' => $sheet->distributions->count(),
            ];
        }

        if ($action === 'issue') {
            $sheet = DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->findOrFail((int) $payload['sheet_id']);
            $issued = $service->issue($sheet, $context->user);

            return [
                'sheet_id' => (int) $issued->id,
                'number' => $issued->number,
                'situacao' => McpFriendlyFormatter::conferenceStatusLabel($issued->status?->value),
            ];
        }

        if ($action === 'review') {
            $sheet = DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->findOrFail((int) $payload['sheet_id']);
            $reviewed = $service->review($sheet, (string) $payload['decision'], $payload['review_note'] ?? null, $context->user);

            return [
                'sheet_id' => (int) $reviewed->id,
                'number' => $reviewed->number,
                'situacao' => McpFriendlyFormatter::conferenceStatusLabel($reviewed->status?->value),
            ];
        }

        $sheets = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('sales_project_id', $project->id)
            ->whereIn('id', $payload['sheet_ids'])
            ->get();
        $receipt = $service->prepareBilling($sheets, $context->user);

        return [
            'receipt_id' => (int) $receipt->id,
            'receipt_label' => $receipt->formatted_number,
            'situacao' => McpFriendlyFormatter::receiptStatusLabel($receipt->status?->value),
            'distribution_count' => count((array) $receipt->delivery_ids),
        ];
    }
}
