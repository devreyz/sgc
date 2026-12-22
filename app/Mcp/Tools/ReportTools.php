<?php

namespace App\Mcp\Tools;

use App\Filament\Resources\CustomerBillingReceiptResource;
use App\Mcp\McpArtifactService;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Models\AssociateReceipt;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\DeliveryConferenceSheet;
use App\Models\ProductionDelivery;
use App\Models\ServiceOrder;
use App\Services\Accounting\AccountingAccessService;
use App\Services\Accounting\BillingDossierReportService;
use App\Services\AssociateReceiptArchiveService;
use App\Services\DeliveryConferenceSheetService;
use App\Services\DeliveryReportService;
use App\Services\Services\ServiceDocumentService;
use App\Services\Services\ServiceReportLayout;
use App\Services\Services\ServiceReportService;
use App\Services\SystemPdfConfigurationResolver;
use App\Services\TemplatedPdfService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReportTools implements McpToolProvider
{
    public function __construct(private readonly McpArtifactService $artifacts) {}

    public function definitions(McpContext $context): array
    {
        $tools = [
            [
                'name' => 'list_available_reports',
                'description' => 'Lista os relatórios e comprovantes oficiais em PDF que podem ser gerados e enviados como link temporário seguro para o usuário nesta organização.',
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
        ];

        $isDeliveryOperator = $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);

        if ($isDeliveryOperator) {
            $tools[] = [
                'name' => 'generate_delivery_report',
                'description' => 'Gera o relatório operacional oficial de entregas em PDF (por associado, produto ou cliente) com filtros opcionais e devolve um link temporário seguro para envio ao usuário.',
                'scope' => 'mcp:deliveries',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'type' => ['type' => 'string', 'enum' => ['associate', 'product', 'customer']],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'member_queries' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => ['type' => 'string', 'maxLength' => 120],
                        ],
                        'product_ids' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => ['type' => 'integer', 'minimum' => 1],
                        ],
                        'customer_ids' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => ['type' => 'integer', 'minimum' => 1],
                        ],
                    ],
                    'required' => ['sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }

        $tools[] = [
            'name' => 'generate_associate_receipt_pdf',
            'description' => 'Localiza ou gera o PDF oficial do comprovante de entregas do associado com link temporário seguro. Associados comuns só acessam seus próprios comprovantes.',
            'scope' => 'mcp:deliveries',
            'write' => false,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) [
                    'receipt_id' => ['type' => 'integer', 'minimum' => 1],
                    'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                    'member_query' => ['type' => 'string', 'maxLength' => 120],
                    'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                    'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];

        $tools[] = [
            'name' => 'generate_billing_receipt_pdf',
            'description' => 'Gera o PDF oficial do faturamento contábil (folha de cobrança, consolidado ou dossiê: membros, termo de aceite ou documentos) com link temporário seguro.',
            'scope' => 'mcp:accounting',
            'write' => false,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) [
                    'billing_receipt_id' => ['type' => 'integer', 'minimum' => 1],
                    'receipt_number' => ['type' => 'string', 'maxLength' => 64],
                    'dossier_type' => ['type' => 'string', 'enum' => ['receipt', 'organization_receipt', 'members', 'acceptance', 'documents']],
                    'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];

        $tools[] = [
            'name' => 'generate_conference_sheet_pdf',
            'description' => 'Gera o PDF oficial da folha de conferência de entregas (emitida ou prévia de rascunho) com link temporário seguro para envio ao usuário.',
            'scope' => 'mcp:conferences',
            'write' => false,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) [
                    'conference_sheet_id' => ['type' => 'integer', 'minimum' => 1],
                    'sheet_number' => ['type' => 'string', 'maxLength' => 64],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];

        $tools[] = [
            'name' => 'generate_service_order_pdf',
            'description' => 'Gera o PDF oficial da ordem de serviço (via do beneficiário ou da associação) com link temporário seguro.',
            'scope' => 'mcp:services',
            'write' => false,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) [
                    'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                    'order_number' => ['type' => 'string', 'maxLength' => 64],
                    'copy' => ['type' => 'string', 'enum' => ['beneficiary', 'association']],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];

        if ($this->canViewServiceReports($context)) {
            $tools[] = [
                'name' => 'generate_service_report_pdf',
                'description' => 'Gera o relatório oficial de prestação de contas ou conferência de serviços em PDF para um período, com link temporário seguro.',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'service_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'asset_id' => ['type' => 'integer', 'minimum' => 1],
                        'report_type' => ['type' => 'string', 'enum' => ['accountability', 'conference']],
                        'report_scope' => ['type' => 'string', 'enum' => ['both', 'customer', 'provider']],
                    ],
                    'required' => ['date_from', 'date_to'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }

        return $tools;
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_available_reports' => $this->listAvailableReports($context),
            'generate_delivery_report' => $this->generateDeliveryReport($context, $arguments),
            'generate_associate_receipt_pdf' => $this->generateAssociateReceiptPdf($context, $arguments),
            'generate_billing_receipt_pdf' => $this->generateBillingReceiptPdf($context, $arguments),
            'generate_conference_sheet_pdf' => $this->generateConferenceSheetPdf($context, $arguments),
            'generate_service_order_pdf' => $this->generateServiceOrderPdf($context, $arguments),
            'generate_service_report_pdf' => $this->generateServiceReportPdf($context, $arguments),
        };
    }

    private function canManageAllOrders(McpContext $context): bool
    {
        return $context->isAdmin()
            || $context->user->checkPermissionTo('operate_all_service_orders_portal')
            || $context->user->checkPermissionTo('view_service_management');
    }

    private function canViewServiceReports(McpContext $context): bool
    {
        return $context->isAdmin()
            || $context->user->checkPermissionTo('view_service_reports')
            || $context->user->checkPermissionTo('view_service_management');
    }

    private function listAvailableReports(McpContext $context): array
    {
        $isDeliveryOperator = $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);
        $reports = [];

        if ($context->hasScope('mcp:deliveries')) {
            if ($isDeliveryOperator) {
                $reports[] = [
                    'nome' => 'Relatório operacional de entregas',
                    'descricao' => 'Entregas por produtor, por produto ou distribuições por cliente em um projeto e período.',
                ];
            }
            $reports[] = [
                'nome' => 'Comprovante de entregas do associado',
                'descricao' => $isDeliveryOperator
                    ? 'PDF oficial de comprovante de entregas emitidos para produtores.'
                    : 'Seus próprios comprovantes oficiais de entregas em PDF.',
            ];
        }

        if ($context->hasScope('mcp:accounting')) {
            $reports[] = [
                'nome' => 'Faturamento contábil e dossiê',
                'descricao' => 'Folha de faturamento (cliente ou consolidada), relação de membros, termo de aceite e checklist de documentos.',
            ];
        }

        if ($context->hasScope('mcp:conferences')) {
            $reports[] = [
                'nome' => 'Folha de conferência de entregas',
                'descricao' => 'PDF oficial da folha de conferência emitida ou prévia de rascunho.',
            ];
        }

        if ($context->hasScope('mcp:services')) {
            $reports[] = [
                'nome' => 'Ordem de serviço em PDF',
                'descricao' => 'Via do beneficiário ou via da associação de uma ordem de serviço.',
            ];
            if ($this->canViewServiceReports($context)) {
                $reports[] = [
                    'nome' => 'Relatório de serviços',
                    'descricao' => 'Prestação de contas ou conferência de serviços com valores a receber, pagar e despesas no período.',
                ];
            }
        }

        return [
            'organizacao' => (string) $context->tenant->name,
            'validade_link_minutos' => (int) config('mcp.ephemeral_link_ttl_minutes', 15),
            'relatorios_disponiveis' => $reports,
            'mensagem' => 'Todos os PDFs são gerados com link temporário e privado para envio seguro ao usuário.',
        ];
    }

    private function generateDeliveryReport(McpContext $context, array $arguments): array
    {
        if (! $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador'])) {
            throw ValidationException::withMessages(['authorization' => 'Seu perfil não permite gerar relatórios operacionais de entregas.']);
        }

        $project = McpLookup::project($context, (int) $arguments['sales_project_id'])->load('tenant');
        $type = (string) ($arguments['type'] ?? 'associate');

        $associateIds = [];
        if (! empty($arguments['member_queries'])) {
            foreach ($arguments['member_queries'] as $query) {
                $res = McpLookup::resolveAssociate($context, null, (string) $query, $project);
                if ($res['status'] !== 'resolved') {
                    return [
                        'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                        'busca' => (string) $query,
                        'message' => 'Confirme qual membro incluir no relatório pelo nome ou apelido.',
                        'candidates' => $res['candidates'] ?? [],
                    ];
                }
                $associateIds[] = (int) $res['model']->id;
            }
        }

        $filters = array_filter([
            'type' => $type,
            'date_from' => $arguments['date_from'] ?? null,
            'date_to' => $arguments['date_to'] ?? null,
            'associate_ids' => $associateIds !== [] ? array_values(array_unique($associateIds)) : null,
            'product_ids' => ! empty($arguments['product_ids']) ? array_map('intval', $arguments['product_ids']) : null,
            'customer_ids' => ! empty($arguments['customer_ids']) ? array_map('intval', $arguments['customer_ids']) : null,
        ], fn (mixed $v): bool => $v !== null);

        $report = app(DeliveryReportService::class)->build($project, $filters);
        if ($report['rows']->isEmpty()) {
            return [
                'situacao' => 'Sem registros para o filtro',
                'projeto' => (string) $project->title,
                'mensagem' => 'Nenhuma entrega foi encontrada para esse filtro. Tente ampliar o período ou revisar os filtros.',
            ];
        }

        $title = match ($type) {
            'product' => 'Entregas por Produto',
            'customer' => 'Distribuições por Cliente',
            default => 'Entregas por '.$project->tenant->associateTerm(),
        };
        $templateView = match ($type) {
            'product' => 'pdf.deliveries-by-product',
            'customer' => 'pdf.distributions-by-customer',
            default => 'pdf.deliveries-by-associate',
        };
        $slug = match ($type) {
            'product' => 'entregas-por-produto',
            'customer' => 'distribuicoes-por-cliente',
            default => 'entregas-por-membro',
        };

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.delivery-operational-report', $report + [
            'tenant' => $project->tenant,
            'title' => $title,
            'subtitle' => $project->title,
            'generated_at' => now()->format('d/m/Y H:i'),
        ], array_merge(
            $pdfService->systemPdfOptions($templateView, $title, $project->type, (int) $project->tenant_id),
            [
                'paper' => 'a4',
                'orientation' => $report['preferences']['orientation'],
                'prefer_runtime_layout' => true,
                'configuration_view' => $templateView,
            ],
        ));

        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.delivery',
            title: "{$title} — {$project->title}",
            filename: "{$slug}-".Str::slug($project->title).'-'.now()->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
            bytes: $pdf->output(),
            metadata: ['sales_project_id' => (int) $project->id, 'type' => $type],
        );

        return [
            'situacao' => 'Relatório gerado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'projeto' => (string) $project->title,
            'tipo_relatorio' => $title,
            'total_registros' => $report['rows']->count(),
            'resumo' => $report['totals'] ?? [],
            'arquivo_para_envio' => $link,
        ];
    }

    private function generateAssociateReceiptPdf(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $isOperator = $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);

        $associateId = null;
        if (! $isOperator) {
            $associateId = $context->associate?->id ?? -1;
        } elseif (filled($arguments['member_query'] ?? null)) {
            $res = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query']);
            if ($res['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => 'Confirme qual membro deseja consultar pelo nome ou apelido.',
                    'candidates' => $res['candidates'] ?? [],
                ];
            }
            $associateId = (int) $res['model']->id;
        }

        $query = AssociateReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->when(isset($arguments['receipt_id']), fn ($q) => $q->whereKey((int) $arguments['receipt_id']))
            ->when(isset($arguments['sales_project_id']), fn ($q) => $q->where('sales_project_id', (int) $arguments['sales_project_id']))
            ->when($associateId !== null, fn ($q) => $q->where('associate_id', $associateId))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('issued_at', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('issued_at', '<=', $arguments['date_to']))
            ->with(['project:id,title', 'associate:id,tenant_id,user_id,nickname'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        $receipts = $query->limit((int) ($arguments['limit'] ?? 10))->get();
        if ($receipts->isEmpty()) {
            return [
                'situacao' => 'Nenhum comprovante encontrado',
                'mensagem' => 'Não encontramos comprovantes de associado com os filtros informados.',
            ];
        }

        if ($receipts->count() > 1 && empty($arguments['receipt_id'])) {
            return [
                'situacao' => 'Vários comprovantes encontrados',
                'mensagem' => 'Encontrei mais de um comprovante. Escolha qual deseja baixar informando o projeto, período ou número interno.',
                'comprovantes' => $receipts->map(fn (AssociateReceipt $r): array => [
                    'receipt_id' => (int) $r->id,
                    'numero' => (string) $r->formatted_number,
                    'projeto' => (string) ($r->project?->title ?? 'Projeto'),
                    'emitido_em' => $r->issued_at?->format('d/m/Y'),
                    'valor_liquido' => $r->total_net !== null ? (float) $r->total_net : null,
                ])->all(),
            ];
        }

        $receipt = $receipts->first();
        $pdf = app(AssociateReceiptArchiveService::class)->generatePdf($receipt);
        $label = str_replace('/', '-', (string) $receipt->formatted_number);
        $title = "Comprovante de Entregas {$receipt->formatted_number}";

        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.associate_receipt',
            title: $title,
            filename: "comprovante-{$label}.pdf",
            mimeType: 'application/pdf',
            bytes: $pdf->output(),
            metadata: ['receipt_id' => (int) $receipt->id],
        );

        return [
            'situacao' => 'Comprovante gerado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'numero' => (string) $receipt->formatted_number,
            'projeto' => (string) ($receipt->project?->title ?? ''),
            'emitido_em' => $receipt->issued_at?->format('d/m/Y'),
            'arquivo_para_envio' => $link,
        ];
    }

    private function generateBillingReceiptPdf(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $access = app(AccountingAccessService::class);

        $query = $access->scopeBillings(
            CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $tenantId),
            $context->user,
            $tenantId,
        );

        if (isset($arguments['billing_receipt_id'])) {
            $query->whereKey((int) $arguments['billing_receipt_id']);
        } elseif (filled($arguments['receipt_number'] ?? null)) {
            $raw = trim((string) $arguments['receipt_number']);
            $query->where(function ($sub) use ($raw): void {
                $sub->where('receipt_label', 'like', "%{$raw}%")
                    ->orWhere('receipt_number', (int) preg_replace('/\D+/', '', $raw));
            });
        } else {
            throw ValidationException::withMessages(['billing_receipt_id' => 'Informe o faturamento (pelo número ou seleção da lista) para gerar o PDF.']);
        }

        $billing = $query->with(['tenant', 'project', 'customer', 'organization'])->firstOrFail();
        $dossierType = (string) ($arguments['dossier_type'] ?? 'receipt');

        if (in_array($dossierType, ['members', 'acceptance', 'documents'], true)) {
            $projectId = $dossierType !== 'documents' && isset($arguments['sales_project_id'])
                ? (int) $arguments['sales_project_id']
                : null;
            $report = app(BillingDossierReportService::class)->capture($billing, 'billing', $projectId);
            $definition = BillingDossierReportService::TYPES[$dossierType];
            $report['title'] = $definition['title'];
            $report['report_type'] = $dossierType;

            $pdf = app(TemplatedPdfService::class)->generateSystemPdf($definition['view'], [
                'report' => $report,
                'title' => $definition['title'],
                'tenant' => $report['tenant'],
                'project' => $report['project'],
                'generated_at' => $report['captured_at'],
            ], [
                'title' => $definition['title'],
                'report_context' => $report['report_context'],
            ]);

            $title = "{$definition['title']} — {$billing->formatted_number}";
            $filename = Str::slug($definition['title'].'-'.$billing->formatted_number).'.pdf';
        } else {
            $projects = $billing->includedProjects();
            $projectIds = $projects->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $deliveryIds = collect($billing->delivery_ids)->map(fn ($id): int => (int) $id)->filter()->unique();
            if ($deliveryIds->isEmpty()) {
                $deliveryIds = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('billing_receipt_id', $billing->id)
                    ->pluck('id');
            }
            if ($deliveryIds->isEmpty()) {
                throw ValidationException::withMessages(['billing_receipt_id' => 'Este faturamento ainda não possui distribuições para gerar o PDF.']);
            }

            $distributions = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->when($projectIds !== [], fn ($q) => $q->whereIn('sales_project_id', $projectIds))
                ->whereNotNull('parent_delivery_id')
                ->whereIn('id', $deliveryIds)
                ->with(['product', 'customer.priceTable'])
                ->orderBy('delivery_date')
                ->get();

            $feeColumns = collect($billing->documentLines())
                ->flatMap(fn (array $line): array => array_keys((array) ($line['fee_values'] ?? [])))
                ->unique()->values()->all();
            $columns = array_values(array_unique(['unit_price', 'gross', ...$feeColumns, 'net', 'quantity_total']));

            $organizationReport = $dossierType === 'organization_receipt' || ($billing->organization && ! $billing->customer);
            $view = $organizationReport ? 'pdf.customer-organization-receipt' : 'pdf.customer-billing-receipt';
            $columns = app(SystemPdfConfigurationResolver::class)->billingReceiptColumns(
                $view, $tenantId, $billing->project?->type, $columns, useTemplateDefaults: true,
            );

            $data = $organizationReport
                ? CustomerBillingReceiptResource::buildOrganizationReportData(
                    $distributions, $billing, $billing->tenant, $billing->project, $billing->organization, $projects, $columns,
                )
                : CustomerBillingReceiptResource::buildCustomerReceiptData(
                    $distributions, $billing, $billing->tenant, $billing->project, $billing->customer, $projects, $columns,
                );
            $data['table_scale'] = 100;
            $data['is_draft_preview'] = $billing->isEditable();

            $pdfService = app(TemplatedPdfService::class);
            $title = $organizationReport
                ? "Faturamento Consolidado {$billing->formatted_number}"
                : "Faturamento {$billing->formatted_number}";
            $pdf = $pdfService->generateSystemPdf($view, $data, $pdfService->systemPdfOptions(
                $view,
                $organizationReport ? 'Faturamento Consolidado de Produtos' : 'Faturamento de Produtos — Cliente',
                $billing->project?->type,
                $tenantId,
            ));
            $filename = 'faturamento-'.str_replace('/', '-', (string) $billing->formatted_number).'-'.Str::slug($billing->recipient_name ?: 'cliente').'.pdf';
        }

        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.billing',
            title: $title,
            filename: $filename,
            mimeType: 'application/pdf',
            bytes: $pdf->output(),
            metadata: ['billing_receipt_id' => (int) $billing->id, 'dossier_type' => $dossierType],
        );

        return [
            'situacao' => 'PDF de faturamento gerado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'numero_faturamento' => (string) $billing->formatted_number,
            'destinatario' => (string) ($billing->recipient_name ?: ''),
            'valor_liquido' => $billing->total_net !== null ? (float) $billing->total_net : null,
            'arquivo_para_envio' => $link,
        ];
    }

    private function generateConferenceSheetPdf(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $query = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['tenant', 'project', 'customer', 'organization']);

        if (isset($arguments['conference_sheet_id'])) {
            $query->whereKey((int) $arguments['conference_sheet_id']);
        } elseif (filled($arguments['sheet_number'] ?? null)) {
            $raw = trim((string) $arguments['sheet_number']);
            $query->where('number', 'like', "%{$raw}%");
        } else {
            throw ValidationException::withMessages(['conference_sheet_id' => 'Informe qual folha de conferência deseja gerar.']);
        }

        $sheet = $query->firstOrFail();
        $snapshot = $sheet->snapshot ?: app(DeliveryConferenceSheetService::class)->previewSnapshot($sheet);

        $customerIds = collect($snapshot['rows'] ?? [])->pluck('customer.id')->filter()->unique();
        $customerNames = Customer::withTrashed()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $customerIds)
            ->get(['id', 'name', 'trade_name'])
            ->mapWithKeys(fn (Customer $customer) => [$customer->id => $customer->report_name]);

        $pdfService = app(TemplatedPdfService::class);
        $options = $pdfService->systemPdfOptions('pdf.delivery-conference-sheet', 'Folha de Conferência de Entregas', $sheet->project?->type, $tenantId);
        $pdf = $pdfService->generateSystemPdf('pdf.delivery-conference-sheet', compact('sheet', 'snapshot', 'customerNames'), $options)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', true);

        $number = str_replace('/', '-', (string) $sheet->formatted_number);
        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.conference',
            title: "Folha de Conferência {$sheet->formatted_number}",
            filename: "conferencia-{$number}-r{$sheet->revision}.pdf",
            mimeType: 'application/pdf',
            bytes: $pdf->output(),
            metadata: ['conference_sheet_id' => (int) $sheet->id],
        );

        return [
            'situacao' => 'Folha de conferência gerada com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'numero' => (string) $sheet->formatted_number,
            'projeto' => (string) ($sheet->project?->title ?? ''),
            'previa' => ! $sheet->snapshot,
            'arquivo_para_envio' => $link,
        ];
    }

    private function generateServiceOrderPdf(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $canAll = $this->canManageAllOrders($context);

        $query = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['service', 'serviceProvider', 'execution.compositionLines', 'execution.obligations.adjustments']);

        if (isset($arguments['service_order_id'])) {
            $query->whereKey((int) $arguments['service_order_id']);
        } elseif (filled($arguments['order_number'] ?? null)) {
            $query->where('number', 'like', '%'.trim((string) $arguments['order_number']).'%');
        } else {
            throw ValidationException::withMessages(['service_order_id' => 'Informe o número ou identificador da ordem de serviço.']);
        }

        $order = $query->firstOrFail();

        if (! $canAll) {
            $isOwnProvider = $context->provider && (int) $order->service_provider_id === (int) $context->provider->id;
            $isOwnAssociate = $context->associate && (int) $order->associate_id === (int) $context->associate->id;
            if (! $isOwnProvider && ! $isOwnAssociate) {
                throw ValidationException::withMessages(['authorization' => 'Você só pode gerar o PDF das suas próprias ordens de serviço.']);
            }
        }

        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Esta ordem ainda não possui execução vinculada.']);
        }

        $copy = (string) ($arguments['copy'] ?? 'beneficiary');
        $financialVisible = $canAll
            || $context->user->checkPermissionTo('view_service_receivables')
            || $context->user->checkPermissionTo('manage_service_receivables');

        $response = app(ServiceDocumentService::class)->orderPdf($context->tenant, $order, $copy, $financialVisible, false);
        $bytes = (string) $response->getContent();
        $copyLabel = $copy === 'beneficiary' ? 'Via do beneficiário' : 'Via da associação';

        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.service_order',
            title: "Ordem de Serviço {$order->number} ({$copyLabel})",
            filename: 'ordem-servico-'.Str::slug($order->number.'-'.$copy).'.pdf',
            mimeType: 'application/pdf',
            bytes: $bytes,
            metadata: ['service_order_id' => (int) $order->id, 'copy' => $copy],
        );

        return [
            'situacao' => 'PDF da ordem de serviço gerado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'numero_ordem' => (string) $order->number,
            'servico' => (string) ($order->service?->name ?? ''),
            'via' => $copyLabel,
            'arquivo_para_envio' => $link,
        ];
    }

    private function generateServiceReportPdf(McpContext $context, array $arguments): array
    {
        if (! $this->canViewServiceReports($context)) {
            throw ValidationException::withMessages(['authorization' => 'Seu perfil não permite gerar relatórios de serviços.']);
        }

        $from = Carbon::parse((string) $arguments['date_from']);
        $to = Carbon::parse((string) $arguments['date_to']);
        $reportType = (string) ($arguments['report_type'] ?? 'accountability');
        $reportLayout = new ServiceReportLayout(['report_scope' => (string) ($arguments['report_scope'] ?? 'both')]);

        $summary = app(ServiceReportService::class)->summary(
            (int) $context->tenant->id,
            $from,
            $to,
            isset($arguments['service_provider_id']) ? (int) $arguments['service_provider_id'] : null,
            isset($arguments['service_id']) ? (int) $arguments['service_id'] : null,
            isset($arguments['asset_id']) ? (int) $arguments['asset_id'] : null,
            [],
        );

        $tenant = $context->tenant;
        $view = $reportType === 'conference' ? 'pdf.service-conference' : 'pdf.service-accountability';
        $title = $reportType === 'conference' ? 'Relatório de conferência de serviços' : 'Prestação de contas de serviços';
        $extra = $reportType === 'accountability' ? ['suppress_internal_footer' => true] : [];

        $pdf = app(TemplatedPdfService::class)->generateSystemPdf(
            $view,
            compact('summary', 'tenant', 'reportLayout') + $extra,
            ['title' => $title, 'paper' => 'a4', 'orientation' => 'landscape', 'prefer_runtime_layout' => true],
        );

        $filename = ($reportType === 'conference' ? 'conferencia-servicos' : 'prestacao-servicos')
            .'-'.$from->format('Y-m-d').'-a-'.$to->format('Y-m-d').'.pdf';

        $link = $this->artifacts->issueDownloadLink(
            context: $context,
            purpose: 'report.service_accountability',
            title: "{$title} ({$from->format('d/m/Y')} a {$to->format('d/m/Y')})",
            filename: $filename,
            mimeType: 'application/pdf',
            bytes: $pdf->output(),
            metadata: ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'report_type' => $reportType],
        );

        return [
            'situacao' => 'Relatório de serviços gerado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'periodo' => "{$from->format('d/m/Y')} a {$to->format('d/m/Y')}",
            'tipo_relatorio' => $title,
            'resumo' => [
                'execucoes' => (int) ($summary['executions'] ?? 0),
                'valor_a_receber' => (float) ($summary['service_value'] ?? 0),
                'valor_recebido' => (float) ($summary['received'] ?? 0),
                'valor_a_pagar_prestadores' => (float) ($summary['provider_due'] ?? 0),
                'despesas_servico' => (float) ($summary['service_expense_total'] ?? 0),
            ],
            'arquivo_para_envio' => $link,
        ];
    }
}
