<?php

namespace App\Models;

use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class DocumentTemplate extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (self $template): void {
            $template->tenant_id = $template->tenant_id ?: session('tenant_id');
            if ($template->customer_id && $template->organization_id) {
                throw \Illuminate\Validation\ValidationException::withMessages(['organization_id' => 'Escolha um cliente específico ou uma organização compradora, não ambos.']);
            }
            foreach (['sales_project_id' => SalesProject::class, 'customer_id' => Customer::class, 'organization_id' => Organization::class] as $field => $model) {
                if ($template->getAttribute($field) && ! $model::withoutGlobalScopes()->where('tenant_id', $template->tenant_id)
                    ->whereNull('deleted_at')->whereKey($template->getAttribute($field))->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$field => 'O contexto deve pertencer à organização atual.']);
                }
            }
            if ($template->isDirty('report_contents') && is_array($template->report_contents)) {
                $template->report_contents = collect($template->report_contents)
                    ->only(array_keys(\App\Services\Accounting\BillingDossierReportService::CONTENT_SLOTS))
                    ->map(fn ($html) => filled($html) ? app(\App\Services\DocumentContentSanitizer::class)->sanitize((string) $html) : null)->all();
            }
            if (\App\Services\Accounting\BillingDossierReportService::isReportKey($template->system_template_key)
                && $template->isDirty('section_order') && is_array($template->section_order)) {
                $allowed = array_keys(self::getSystemTemplateDefinitions()[$template->system_template_key]['sections'] ?? []);
                $template->section_order = array_values(array_unique(array_intersect($template->section_order, $allowed)));
            }
            if (! $template->is_active || $template->template_category !== 'system' || ! $template->system_template_key) {
                return;
            }

            static::withoutGlobalScopes()
                ->where('tenant_id', $template->tenant_id)
                ->where('template_category', 'system')
                ->where('system_template_key', $template->system_template_key)
                ->where('project_type', $template->project_type)
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('document_templates', 'sales_project_id'), fn ($query) => $query
                    ->where('sales_project_id', $template->sales_project_id)
                    ->where('customer_id', $template->customer_id)
                    ->where('organization_id', $template->organization_id))
                ->when($template->exists, fn ($query) => $query->whereKeyNot($template->getKey()))
                ->update(['is_active' => false]);
        });
    }

    protected $fillable = [
        'tenant_id',
        'name',
        'type',
        'template_category',
        'system_template_key',
        'project_type',
        'sales_project_id',
        'customer_id',
        'organization_id',
        'report_contents',
        'consent_enabled',
        'consent_position',
        'consent_content_before',
        'consent_content',
        'show_recipient_signature',
        'show_representative_signature',
        'show_verification_qr',
        'show_issued_date',
        'show_generation_timestamp',
        'receipt_dates',
        'description',
        'content',
        'available_variables',
        'is_active',
        'created_by',
        'header_layout_id',
        'footer_layout_id',
        'cover_layout_id',
        'back_cover_layout_id',
        'visible_sections',
        'visible_columns',
        'custom_fields',
        'paper_size',
        'paper_orientation',
        'table_scale',
        'section_order',
        'color_theme',
        'institutional_settings',
    ];

    protected function casts(): array
    {
        return [
            'available_variables' => 'array',
            'visible_sections' => 'array',
            'visible_columns' => 'array',
            'custom_fields' => 'array',
            'section_order' => 'array',
            'report_contents' => 'array',
            'is_active' => 'boolean',
            'consent_enabled' => 'boolean',
            'show_recipient_signature' => 'boolean',
            'show_representative_signature' => 'boolean',
            'show_verification_qr' => 'boolean',
            'show_issued_date' => 'boolean',
            'show_generation_timestamp' => 'boolean',
            'receipt_dates' => 'array',
            'table_scale' => 'integer',
            'institutional_settings' => 'array',
        ];
    }

    /**
     * Resolves a system PDF definition by Blade view so generation and the
     * administrative catalog always use the same source of truth.
     */
    public static function systemDefinitionForView(string $view): ?array
    {
        foreach (static::getSystemTemplateDefinitions() as $key => $definition) {
            if (($definition['blade_view'] ?? null) === $view) {
                return ['key' => $key] + $definition;
            }
        }

        return null;
    }

    public static function supportsVerificationQr(?string $view): bool
    {
        return in_array($view, [
            'pdf.project-associate-receipt',
            'pdf.associate-portal-receipt',
            'pdf.customer-billing-receipt',
            'pdf.customer-organization-receipt',
            'pdf.financial-receipt',
            'pdf.service-order',
        ], true);
    }

    public static function supportsIssuedDate(?string $view): bool
    {
        return $view !== null && (static::systemDefinitionForView($view)['type'] ?? null) === 'receipt';
    }

    // Template categories
    const CATEGORIES = [
        'system' => 'PDF do Sistema',
        'custom' => 'Personalizado',
    ];

    // Available template types
    public const TYPES = [
        'official_letter' => 'Ofício',
        'contract' => 'Contrato',
        'declaration' => 'Declaração',
        'receipt' => 'Recibo',
        'authorization' => 'Autorização',
        'minutes' => 'Ata',
        'notice' => 'Edital',
        'communication' => 'Comunicado',
        'request' => 'Requerimento',
        'term' => 'Termo',
        'report' => 'Relatório',
        'other' => 'Outro',
    ];

    // Paper sizes
    const PAPER_SIZES = [
        'a4' => 'A4',
        'a3' => 'A3',
        'letter' => 'Letter',
        'legal' => 'Legal',
    ];

    // Paper orientations
    const PAPER_ORIENTATIONS = [
        'portrait' => 'Retrato',
        'landscape' => 'Paisagem',
    ];

    // Color themes for PDF generation
    const COLOR_THEMES = [
        'org' => 'Cores da Organização',
        'blue' => 'Azul',
        'green' => 'Verde',
        'teal' => 'Teal',
        'purple' => 'Roxo',
        'orange' => 'Laranja',
        'red' => 'Vermelho',
        'gray' => 'Cinza',
        'dark' => 'Escuro',
    ];

    // Color theme primary/accent definitions
    public static function getThemeColors(string $theme, ?string $orgPrimary = null, ?string $orgAccent = null): array
    {
        return match ($theme) {
            'blue' => ['primary' => '#1e40af', 'accent' => '#3b82f6'],
            'green' => ['primary' => '#065f46', 'accent' => '#10b981'],
            'teal' => ['primary' => '#0f766e', 'accent' => '#14b8a6'],
            'purple' => ['primary' => '#6b21a8', 'accent' => '#a855f7'],
            'orange' => ['primary' => '#c2410c', 'accent' => '#f97316'],
            'red' => ['primary' => '#991b1b', 'accent' => '#ef4444'],
            'gray' => ['primary' => '#374151', 'accent' => '#6b7280'],
            'dark' => ['primary' => '#111827', 'accent' => '#1f2937'],
            default => ['primary' => $orgPrimary ?? '#1e40af', 'accent' => $orgAccent ?? '#3b82f6'],
        };
    }

    // Custom field types
    const FIELD_TYPES = [
        'text' => 'Texto',
        'textarea' => 'Texto Longo',
        'number' => 'Número',
        'currency' => 'Valor Monetário',
        'date' => 'Data',
        'select' => 'Seleção',
    ];

    /**
     * System template definitions: key => [label, blade_view, sections, columns]
     */
    public static function getSystemTemplateDefinitions(): array
    {
        return [
            \App\Services\Documents\ProgramDeliveryReport::KEY => [
                'label' => 'Relatório de pré-transmissão PAA',
                'blade_view' => \App\Services\Documents\ProgramDeliveryReport::VIEW,
                'type' => 'report',
                'description' => 'Conferência interna de produtos e valores brutos por fornecedor.',
                'project_types' => ['paa'],
            ],
            \App\Services\Documents\ProgramDeliveryReport::PNAE_KEY => [
                'label' => 'Relatório de fornecimento PNAE',
                'blade_view' => \App\Services\Documents\ProgramDeliveryReport::PNAE_VIEW,
                'type' => 'report',
                'description' => 'Relação interna de produtos entregues e valores brutos por fornecedor do PNAE.',
                'project_types' => ['pnae'],
            ],
            AnalyticalDeliveryReport::KEY => [
                'label' => 'Relatório Analítico de Entregas',
                'blade_view' => AnalyticalDeliveryReport::VIEW,
                'type' => 'report',
                'description' => 'Distribuições aprovadas consolidadas por produto, produtor e cliente em um ou mais projetos.',
                'sections' => [
                    'context' => 'Período e filtros',
                    'detail' => 'Distribuições agrupadas',
                    'products' => 'Totais por produto',
                    'totals' => 'Total geral',
                ],
                'columns' => AnalyticalDeliveryReport::COLUMNS,
                'default_columns' => ['organization', 'quantity', 'unit_price', 'gross', 'net'],
                'paper_orientation' => 'landscape',
            ],
            'pre_distribution_sheet' => [
                'label' => 'Relação de Produtos Entregues (Pré-distribuições)',
                'blade_view' => 'pdf.pre-distribution-sheet',
                'type' => 'report',
                'description' => 'Planilha operacional com produtos entregues e quantidades por cliente e projeto.',
                'sections' => ['context' => 'Planilha, projeto e destinatário', 'notes' => 'Observações da planilha', 'table' => 'Relação de produtos entregues', 'totals' => 'Subtotal estimado'],
                'columns' => ['customers' => 'Quantidade por cliente', 'unit_price' => 'Valor unitário de referência', 'gross' => 'Valor total estimado'],
            ],
            'billing_member_deliveries' => [
                'label' => 'Relatório de Entregas por Associado do Faturamento',
                'blade_view' => 'pdf.billing-member-deliveries', 'type' => 'report',
                'description' => 'Seções por cliente, com associados, produtos, quantidades, preços e ajustes, sem registro financeiro.',
                'sections' => ['context' => 'Cliente, projeto e período', 'summary' => 'Resumo do período', 'members' => 'Dados dos associados', 'table' => 'Produtos por associado', 'signature' => 'Responsável pelo relatório'],
                'default_sections' => ['context', 'members', 'table'],
                'columns' => ['quantity' => 'Quantidade entregue', 'unit_price' => 'Valor unitário', 'gross' => 'Valor total', 'adjustments' => 'Taxas, descontos e acréscimos do cliente', 'dates' => 'Período das entregas', 'count' => 'Número de distribuições'],
                'default_columns' => ['quantity', 'unit_price', 'gross', 'adjustments'],
            ],
            'billing_acceptance_term' => [
                'label' => 'Termo de Recebimento e Aceitabilidade',
                'blade_view' => 'pdf.billing-acceptance-term', 'type' => 'report',
                'description' => 'Relação física de produtos entregues ao destinatário para conferência, sem quitação financeira.',
                'sections' => ['context' => 'Cliente, projeto e período', 'summary' => 'Resumo', 'declaration' => 'Texto do termo', 'table' => 'Produtos recebidos', 'signature' => 'Conferência e assinaturas'],
                'default_sections' => ['context', 'table'],
                'columns' => ['quantity' => 'Quantidade comercializada', 'unit_price' => 'Valor unitário', 'gross' => 'Valor total', 'dates' => 'Período das entregas', 'count' => 'Número de distribuições'],
                'default_columns' => ['quantity', 'unit_price', 'gross'],
            ],
            'billing_document_register' => [
                'label' => 'Relação de Documentos do Faturamento',
                'blade_view' => 'pdf.billing-document-register', 'type' => 'report',
                'description' => 'Inventário dos comprovantes e anexos vinculados, com identificação de seus titulares.',
                'sections' => ['context' => 'Faturamento e destinatário', 'summary' => 'Resumo dos documentos', 'table' => 'Relação de documentos e titulares', 'signature' => 'Responsável pela conferência'],
                'default_sections' => ['context', 'summary', 'table'],
                'columns' => ['status' => 'Situação', 'date' => 'Data', 'quantity' => 'Distribuições nesta folha'],
                'default_columns' => ['status', 'date', 'quantity'],
            ],
            'deliveries_associate' => [
                'label' => 'Entregas por Membro',
                'blade_view' => 'pdf.deliveries-by-associate',
                'type' => 'report',
                'description' => 'Relatório de entregas agrupadas por membro da organização',
                'sections' => [
                    'filters' => 'Filtros Aplicados',
                    'summary_cards' => 'Cards de Resumo',
                    'deliveries' => 'Tabela de Entregas',
                    'totals' => 'Totais por Grupo',
                ],
                'columns' => [
                    'date' => 'Data',
                    'project' => 'Projeto',
                    'product' => 'Produto',
                    'quantity' => 'Quantidade',
                    'unit_value' => 'Valor Unitário',
                    'gross_value' => 'Valor Bruto',
                    'admin_fee' => 'Taxa Adm.',
                    'net_value' => 'Valor Líquido',
                    'status' => 'Status',
                ],
                'default_columns' => ['date', 'product', 'quantity', 'gross_value', 'net_value'],
                'paper_orientation' => 'landscape',
            ],
            'deliveries_product' => [
                'label' => 'Entregas por Produto',
                'blade_view' => 'pdf.deliveries-by-product',
                'type' => 'report',
                'description' => 'Relatório de entregas agrupadas por produto',
                'sections' => [
                    'filters' => 'Filtros Aplicados',
                    'summary_cards' => 'Cards de Resumo',
                    'deliveries' => 'Tabela de Entregas',
                    'totals' => 'Totais por Grupo',
                ],
                'columns' => [
                    'date' => 'Data',
                    'associate' => 'Membro',
                    'quantity' => 'Quantidade',
                    'unit_value' => 'Valor Unitário',
                    'gross_value' => 'Valor Bruto',
                    'admin_fee' => 'Taxa Adm.',
                    'net_value' => 'Valor Líquido',
                    'status' => 'Status',
                ],
                'default_columns' => ['date', 'associate', 'quantity', 'gross_value', 'net_value'],
                'paper_orientation' => 'landscape',
            ],
            'deliveries_report' => [
                'label' => 'Relatório Geral de Entregas',
                'blade_view' => 'pdf.deliveries-report-v2',
                'type' => 'report',
                'description' => 'Relatório geral de entregas com filtros',
                'sections' => [
                    'filters' => 'Filtros Aplicados',
                    'summary_cards' => 'Cards de Resumo',
                    'data_table' => 'Tabela de Dados',
                ],
                'columns' => [
                    'date' => 'Data',
                    'associate' => 'Associado',
                    'product' => 'Produto',
                    'quantity' => 'Quantidade',
                    'gross_value' => 'Valor Bruto',
                    'admin_fee' => 'Taxa Adm.',
                    'net_value' => 'Valor Líquido',
                    'status' => 'Status',
                    'project' => 'Projeto',
                ],
                'default_columns' => ['date', 'project', 'associate', 'product', 'quantity', 'status'],
                'paper_orientation' => 'landscape',
            ],
            'delivery_sheet' => [
                'label' => 'Ficha de Entrega',
                'blade_view' => 'pdf.delivery-sheet',
                'type' => 'other',
                'description' => 'Ficha para conferencia de produtos e quantidades destinadas a um cliente',
                'sections' => ['customer_info' => 'Dados do Cliente', 'items' => 'Produtos', 'signature' => 'Conferencia'],
                'columns' => ['product' => 'Produto', 'quantity' => 'Quantidade', 'unit' => 'Unidade', 'unit_value' => 'Valor Unitario'],
                'default_columns' => ['product', 'quantity', 'unit'],
                'paper_orientation' => 'landscape',
            ],
            'delivery_conference_sheet' => [
                'label' => 'Folha de Conferência de Entregas',
                'blade_view' => 'pdf.delivery-conference-sheet',
                'type' => 'report',
                'description' => 'Evidência operacional sem valor fiscal das quantidades efetivamente distribuídas',
                'sections' => [
                    'document_info' => 'Identificação',
                    'recipient_info' => 'Destinatário e projeto',
                    'distributions' => 'Checklist de produtos',
                    'financial_summary' => 'Resumo financeiro',
                    'signature' => 'Assinatura e data de entrega',
                ],
                'default_sections' => ['document_info', 'recipient_info', 'distributions', 'signature'],
                'columns' => [
                    'date' => 'Data / período do produto',
                    'customer' => 'Cliente',
                    'product' => 'Produto',
                    'quantity' => 'Quantidade e unidade',
                    'unit_price' => 'Valor médio unitário',
                    'gross_value' => 'Valor total',
                    'ok' => 'Caixa OK',
                    'correction' => 'Espaço para correção',
                ],
                'default_columns' => ['product', 'quantity', 'ok', 'correction'],
                'paper_orientation' => 'portrait',
            ],
            'distributions_by_customer' => [
                'label' => 'Relatorio de Distribuicoes por Cliente',
                'blade_view' => 'pdf.distributions-by-customer',
                'type' => 'report',
                'description' => 'Relatorio completo das distribuicoes realizadas por cliente',
                'sections' => ['filters' => 'Filtros', 'summary' => 'Resumo', 'distributions' => 'Distribuicoes'],
                'columns' => ['date' => 'Data', 'customer' => 'Cliente', 'product' => 'Produto', 'quantity' => 'Quantidade', 'unit_value' => 'Valor Unitario', 'gross_value' => 'Valor Total'],
                'paper_orientation' => 'landscape',
            ],
            'customer_delivery_statement' => [
                'label' => 'Extrato de Distribuicoes do Cliente',
                'blade_view' => 'pdf.customer-delivery-statement',
                'type' => 'report',
                'description' => 'Extrato de distribuicoes e valores destinados a um cliente',
                'sections' => ['customer_info' => 'Dados do Cliente', 'summary' => 'Resumo', 'distributions' => 'Distribuicoes'],
                'columns' => ['date' => 'Data', 'product' => 'Produto', 'quantity' => 'Quantidade', 'unit_value' => 'Valor Unitario', 'gross_value' => 'Valor Total'],
                'paper_orientation' => 'portrait',
            ],
            'folha_campo' => [
                'label' => 'Folha de Campo',
                'blade_view' => 'pdf.folha-campo',
                'type' => 'other',
                'description' => 'Folha de campo para visitas e registros de projeto',
                'sections' => [
                    'project_info' => 'Informações do Projeto',
                    'associates' => 'Lista de Associados',
                    'signature' => 'Assinaturas',
                ],
                'columns' => [
                    'name' => 'Nome',
                    'cpf' => 'CPF',
                    'property' => 'Propriedade',
                    'quantity' => 'Quantidade',
                    'signature' => 'Assinatura',
                ],
                'paper_orientation' => 'portrait',
            ],
            'project_associate_receipt' => [
                'label' => 'Comprovante Individual de Associado',
                'blade_view' => 'pdf.project-associate-receipt',
                'transaction_date_label' => 'Data da entrega',
                'type' => 'receipt',
                'description' => 'Comprovante de participação e pagamento por associado no projeto',
                'sections' => [
                    'associate_info' => 'Dados do Associado',
                    'project_info' => 'Dados do Projeto',
                    'deliveries' => 'Tabela de entregas detalhadas',
                    'product_totals' => 'Tabela de entregas do período agrupadas por produto',
                    'financial' => 'Resumo Financeiro',
                    'signature' => 'Assinatura',
                ],
                'columns' => [
                    'delivery_date' => 'Data (agrupar produtos do mesmo dia)',
                    'unit_price' => 'Valor Unitário',
                    'gross' => 'Valor Bruto',
                    'admin_fee' => 'Taxa Adm.',
                    'net' => 'Valor Líquido',
                ],
                'default_sections' => ['associate_info', 'project_info', 'deliveries', 'financial', 'signature'],
                'default_columns' => ['delivery_date', 'unit_price', 'gross'],
                'paper_orientation' => 'portrait',
            ],
            'associate_portal_receipt' => [
                'label' => 'Comprovante Simplificado do Portal do Associado',
                'blade_view' => 'pdf.associate-portal-receipt',
                'transaction_date_label' => 'Data da entrega',
                'type' => 'receipt',
                'description' => 'Comprovante resumido para consulta do associado, sem controles administrativos ou assinaturas',
                'sections' => [
                    'associate_info' => 'Associado e Projeto',
                    'financial' => 'Resumo Financeiro',
                    'distributions' => 'Tabela de entregas detalhadas',
                    'product_totals' => 'Tabela de entregas do período agrupadas por produto',
                ],
                'columns' => [
                    'date' => 'Data (agrupar produtos do mesmo dia)',
                    'product' => 'Produto',
                    'customer' => 'Destino',
                    'quantity' => 'Quantidade',
                    'unit_value' => 'Valor Unitário',
                    'gross_value' => 'Valor Total',
                ],
                'default_sections' => ['associate_info', 'financial', 'distributions'],
                'default_columns' => ['date', 'product', 'quantity', 'unit_value', 'gross_value'],
                'paper_orientation' => 'portrait',
            ],
            'associate_payment_statement' => [
                'label' => 'Extrato de Pagamentos do Membro',
                'blade_view' => 'pdf.associate-payment-statement',
                'type' => 'report',
                'description' => 'Extrato de pagamentos vinculados aos comprovantes do membro',
                'sections' => ['associate_info' => 'Dados do Membro', 'payments' => 'Pagamentos', 'summary' => 'Resumo'],
                'columns' => ['date' => 'Data', 'receipt' => 'Comprovante', 'value' => 'Valor', 'status' => 'Status'],
                'paper_orientation' => 'portrait',
            ],
            'associate_receipt_payments' => [
                'label' => 'Comprovante de Pagamentos do Membro',
                'blade_view' => 'pdf.associate-receipt-payments',
                'transaction_date_label' => 'Data do pagamento',
                'type' => 'receipt',
                'description' => 'Comprovante dos pagamentos realizados para um membro',
                'sections' => ['associate_info' => 'Dados do membro e projeto', 'payments' => 'Pagamentos', 'signature' => 'Assinatura', 'financial' => 'Totais'],
                'default_sections' => ['associate_info', 'payments', 'financial'],
                'columns' => ['date' => 'Data', 'value' => 'Valor', 'method' => 'Forma de pagamento', 'reference' => 'Documento'],
                'paper_orientation' => 'portrait',
            ],
            'customer_billing_receipt' => [
                'label' => 'Comprovante Individual de Cliente',
                'blade_view' => 'pdf.customer-billing-receipt',
                'transaction_date_label' => 'Data da entrega',
                'type' => 'receipt',
                'description' => 'Comprovante financeiro das distribuicoes destinadas a um cliente',
                'sections' => [
                    'document_info' => 'Número e período do documento',
                    'customer_info' => 'Dados do Cliente',
                    'project_info' => 'Dados do Projeto',
                    'deliveries' => 'Distribuicoes',
                    'product_totals' => 'Totais gerais por produto',
                    'financial' => 'Resumo Financeiro',
                    'signature' => 'Declaração e assinatura',
                ],
                'columns' => [
                    'delivery_date' => 'Data (agrupar produtos do mesmo dia)',
                    'unit_price' => 'Valor Unitario',
                    'gross' => 'Valor Bruto',
                    'net' => 'Valor Liquido',
                ],
                'default_sections' => ['document_info', 'customer_info', 'project_info', 'deliveries', 'financial', 'signature'],
                'default_columns' => ['unit_price', 'gross'],
                'paper_orientation' => 'portrait',
            ],
            'customer_organization_receipt' => [
                'label' => 'Comprovante de Organizacao Compradora',
                'blade_view' => 'pdf.customer-organization-receipt',
                'transaction_date_label' => 'Data da entrega',
                'type' => 'receipt',
                'description' => 'Comprovante consolidado das distribuicoes destinadas a uma organizacao',
                'sections' => [
                    'document_info' => 'Numero e periodo do documento',
                    'organization_info' => 'Dados da Organizacao',
                    'project_info' => 'Dados do Projeto',
                    'deliveries' => 'Distribuicoes',
                    'product_totals' => 'Totais gerais por produto',
                    'financial' => 'Resumo Financeiro',
                    'signature' => 'Declaração e assinatura',
                ],
                'columns' => [
                    'delivery_date' => 'Data (agrupar produtos do mesmo dia)',
                    'unit_price' => 'Valor Unitario',
                    'gross' => 'Valor Bruto',
                    'net' => 'Valor Liquido',
                ],
                'default_sections' => ['document_info', 'organization_info', 'project_info', 'deliveries', 'financial', 'signature'],
                'default_columns' => ['unit_price', 'gross'],
                'paper_orientation' => 'landscape',
            ],
            'financial_receipt' => [
                'label' => 'Recibo Financeiro de Recebimento',
                'blade_view' => 'pdf.financial-receipt',
                'transaction_date_label' => 'Data do recebimento',
                'type' => 'receipt',
                'description' => 'Recibo emitido para valores recebidos pela organizacao',
                'sections' => [
                    'payer_info' => 'Dados do Pagador',
                    'reference' => 'Referencia',
                    'items' => 'Itens',
                    'financial' => 'Valor Recebido',
                    'signature' => 'Assinatura',
                ],
                'columns' => [
                    'position' => 'Numero do Item',
                    'description' => 'Descricao',
                    'reference' => 'Referencia',
                    'quantity' => 'Quantidade',
                    'unit' => 'Unidade',
                    'unit_price' => 'Valor Unitario',
                    'total' => 'Total',
                ],
                'default_columns' => ['position', 'description', 'reference', 'quantity', 'unit', 'unit_price', 'total'],
                'paper_orientation' => 'portrait',
            ],
            'service_payment_receipt' => [
                'label' => 'Recibo de pagamento de serviços',
                'blade_view' => 'pdf.service-payment-receipt',
                'transaction_date_label' => 'Data do pagamento',
                'type' => 'receipt',
                'description' => 'Recibo de pagamentos vinculados a ordens de serviço ou acordos',
                'sections' => [
                    'payer' => 'Pagador',
                    'financial' => 'Valor e saldo',
                    'method' => 'Forma de pagamento',
                    'reference' => 'Referência e acordo',
                    'orders' => 'Ordens de serviço',
                    'installments' => 'Distribuição por parcela',
                    'registrar' => 'Registrado por',
                ],
                'paper_orientation' => 'portrait',
            ],
            'pdv_receipt' => [
                'label' => 'Comprovante de venda do PDV',
                'blade_view' => 'pdv.receipt',
                'transaction_date_label' => 'Data e hora da venda',
                'type' => 'receipt',
                'print_only' => true,
                'description' => 'Comprovante térmico de venda impresso pelo navegador',
                'sections' => [
                    'customer' => 'Cliente',
                    'operator' => 'Operador',
                    'price_table' => 'Tabela de preços',
                    'items' => 'Itens da venda',
                    'totals' => 'Totais',
                    'payments' => 'Pagamentos',
                    'notes' => 'Observações',
                    'footer' => 'Mensagem e site no rodapé',
                ],
                'paper_orientation' => 'portrait',
            ],
            'project_final_report' => [
                'label' => 'Relatório Final de Projeto',
                'blade_view' => 'pdf.project-final-report-v2',
                'type' => 'report',
                'description' => 'Relatório final consolidado do projeto',
                'sections' => [
                    'executive_summary' => 'Resumo Executivo',
                    'project_info' => 'Informações do Projeto',
                    'deliveries' => 'Entregas Realizadas',
                    'associates' => 'Participação por Associado',
                    'financial' => 'Resumo Financeiro',
                ],
                'columns' => [
                    'associate' => 'Associado',
                    'deliveries' => 'Nº Entregas',
                    'quantity' => 'Quantidade',
                    'gross_value' => 'Valor Bruto',
                    'admin_fee' => 'Taxa Adm.',
                    'net_value' => 'Valor Líquido',
                ],
                'default_columns' => ['associate', 'deliveries', 'quantity', 'gross_value', 'net_value'],
                'paper_orientation' => 'portrait',
            ],
            'cash_movement_report' => [
                'label' => 'Relatório de Movimentação de Caixa',
                'blade_view' => 'pdf.cash-movement-report',
                'type' => 'report',
                'description' => 'Relatório de entradas e saídas financeiras',
                'sections' => [
                    'filters' => 'Filtros Aplicados',
                    'summary' => 'Resumo Financeiro',
                    'transactions' => 'Lançamentos',
                ],
                'columns' => [
                    'date' => 'Data',
                    'description' => 'Descrição',
                    'type' => 'Tipo',
                    'value' => 'Valor',
                    'balance' => 'Saldo',
                ],
                'paper_orientation' => 'portrait',
            ],
            'associate_statement' => [
                'label' => 'Declaração de Associado',
                'blade_view' => 'pdf.associate-statement',
                'type' => 'declaration',
                'description' => 'Declaração confirmando vínculo de associado',
                'sections' => [
                    'header' => 'Cabeçalho',
                    'content' => 'Conteúdo da Declaração',
                    'signature' => 'Assinatura',
                ],
                'columns' => [],
                'paper_orientation' => 'portrait',
            ],
            'service_provider_statement' => [
                'label' => 'Declaração de Prestador de Serviços',
                'blade_view' => 'pdf.service-provider-statement',
                'type' => 'declaration',
                'description' => 'Declaração de prestação de serviços',
                'sections' => [
                    'header' => 'Cabeçalho',
                    'content' => 'Conteúdo da Declaração',
                    'signature' => 'Assinatura',
                ],
                'columns' => [],
                'paper_orientation' => 'portrait',
            ],
            'service_providers_report' => [
                'label' => 'Relatório de Prestadores de Serviços',
                'blade_view' => 'pdf.service-providers-report',
                'type' => 'report',
                'description' => 'Relatório com dados dos prestadores de serviços',
                'sections' => [
                    'filters' => 'Filtros Aplicados',
                    'summary' => 'Resumo',
                    'data_table' => 'Tabela de Prestadores',
                ],
                'columns' => [
                    'date' => 'Data',
                    'description' => 'Descrição',
                    'associate' => 'Associado',
                    'hours' => 'Horas',
                    'value' => 'Valor',
                    'status' => 'Status',
                ],
                'default_columns' => ['date', 'description', 'associate', 'hours', 'value', 'status'],
                'paper_orientation' => 'landscape',
            ],
            'service_internal_note' => [
                'label' => 'Nota Interna de Serviço', 'blade_view' => 'pdf.service-internal-note', 'type' => 'report',
                'description' => 'Execução validada, valores e observações da ordem.',
                'sections' => ['identity' => 'Dados da execução', 'receivable' => 'Valores a receber', 'payable' => 'Remuneração do prestador', 'fields' => 'Campos da execução', 'notes' => 'Observações'],
                'columns' => [],
            ],
            'service_execution' => [
                'label' => 'Comprovante de Execução de Serviço', 'blade_view' => 'pdf.service-execution', 'type' => 'report',
                'description' => 'Identificação, quantidade e dados da execução.',
                'sections' => ['identity' => 'Dados da execução', 'fields' => 'Campos da execução', 'notes' => 'Observações'],
                'columns' => [],
            ],
            'service_negotiation' => [
                'label' => 'Termo de Negociação de Serviços', 'blade_view' => 'pdf.service-negotiation', 'type' => 'contract',
                'description' => 'Identificação das partes, obrigações, parcelas e assinaturas.',
                'sections' => ['identity' => 'Partes do acordo', 'obligations' => 'Obrigações', 'installments' => 'Parcelas e QR', 'signature' => 'Assinaturas'],
                'columns' => [],
            ],
            'service_report' => [
                'label' => 'Prestação de Contas de Serviços', 'blade_view' => 'pdf.service-accountability', 'type' => 'report',
                'description' => 'Execuções, saldos, movimentações e despesas do período.',
                'sections' => ['summary' => 'Resumo do período', 'orders' => 'Ordens e saldos', 'monthly' => 'Resumo mensal', 'composition' => 'Composição dos valores', 'fields' => 'Campos da execução', 'payments' => 'Recebimentos e pagamentos', 'resources' => 'Recursos', 'expenses' => 'Despesas'],
                'default_sections' => ['summary', 'orders', 'monthly', 'payments', 'expenses'],
                'columns' => ['beneficiary' => 'Beneficiário', 'provider' => 'Prestador', 'quantity' => 'Quantidade', 'balances' => 'Saldos'],
                'paper_orientation' => 'landscape',
            ],
            'service_order' => [
                'label' => 'Ordem de Servico',
                'blade_view' => 'pdf.service-order',
                'type' => 'other',
                'description' => 'Ordem de servico emitida para prestadores cadastrados',
                'sections' => ['order_info' => 'Dados da Ordem', 'provider_info' => 'Prestador', 'services' => 'Servicos', 'signature' => 'Assinaturas'],
                'columns' => ['service' => 'Servico', 'quantity' => 'Quantidade', 'value' => 'Valor'],
                'paper_orientation' => 'portrait',
            ],
        ];
    }

    /**
     * Check if this is a system template.
     */
    public function isSystem(): bool
    {
        return $this->template_category === 'system';
    }

    /**
     * Check if a section is visible.
     */
    public function isSectionVisible(string $section): bool
    {
        if (empty($this->visible_sections)) {
            return true;
        }

        return in_array($section, $this->visible_sections);
    }

    /**
     * Check if a column is visible.
     */
    public function isColumnVisible(string $column): bool
    {
        if (empty($this->visible_columns)) {
            return true;
        }

        return in_array($column, $this->visible_columns);
    }

    /**
     * Get section definition for system template.
     */
    public function getSystemDefinition(): ?array
    {
        if (! $this->system_template_key) {
            return null;
        }

        return static::getSystemTemplateDefinitions()[$this->system_template_key] ?? null;
    }

    // Available variable groups
    public static function getAvailableVariables(): array
    {
        return [
            'Cooperativa' => [
                '{{cooperativa.nome}}' => 'Nome da Cooperativa',
                '{{cooperativa.cnpj}}' => 'CNPJ da Cooperativa',
                '{{cooperativa.endereco}}' => 'Endereço da Cooperativa',
                '{{cooperativa.cidade}}' => 'Cidade da Cooperativa',
                '{{cooperativa.estado}}' => 'Estado da Cooperativa',
                '{{cooperativa.telefone}}' => 'Telefone da Cooperativa',
                '{{cooperativa.termo_associado}}' => 'Termo para associado no singular',
                '{{cooperativa.termo_associados}}' => 'Termo para associado no plural',
            ],
            'Associado' => [
                '{{associado.nome}}' => 'Nome do Associado',
                '{{associado.cpf}}' => 'CPF do Associado',
                '{{associado.rg}}' => 'RG do Associado',
                '{{associado.endereco}}' => 'Endereço do Associado',
                '{{associado.cidade}}' => 'Cidade do Associado',
                '{{associado.estado}}' => 'Estado do Associado',
                '{{associado.telefone}}' => 'Telefone do Associado',
                '{{associado.email}}' => 'E-mail do Associado',
                '{{associado.propriedade}}' => 'Nome da Propriedade',
                '{{associado.dap_caf}}' => 'Nº DAP/CAF',
                '{{associado.matricula}}' => 'Nº Matrícula',
            ],
            'Projeto' => [
                '{{projeto.titulo}}' => 'Título do Projeto',
                '{{projeto.numero_contrato}}' => 'Número do Contrato',
                '{{projeto.cliente}}' => 'Nome do Cliente',
                '{{projeto.data_inicio}}' => 'Data de Início',
                '{{projeto.data_inicio_extenso}}' => 'Data de Início por Extenso',
                '{{projeto.data_fim}}' => 'Data de Término',
                '{{projeto.data_fim_extenso}}' => 'Data de Término por Extenso',
                '{{projeto.valor_total}}' => 'Valor Total',
                '{{projeto.valor_total_extenso}}' => 'Valor Total por Extenso (reais e centavos)',
                '{{projeto.taxa_admin}}' => 'Taxa Administrativa (%)',
                '{{projeto.taxa_admin_extenso}}' => 'Taxa Administrativa por Extenso (por cento)',
            ],
            'Financeiro' => [
                '{{financeiro.valor}}' => 'Valor em R$',
                '{{financeiro.valor_extenso}}' => 'Valor por Extenso',
                '{{financeiro.saldo}}' => 'Saldo da Conta',
                '{{financeiro.saldo_extenso}}' => 'Saldo da Conta por Extenso',
            ],
            'Data e Hora' => [
                '{{data.hoje}}' => 'Data de Hoje',
                '{{data.hoje_extenso}}' => 'Data de Hoje por Extenso',
                '{{data.mes_atual}}' => 'Mês Atual',
                '{{data.ano_atual}}' => 'Ano Atual',
                '{{data.ano_atual_extenso}}' => 'Ano Atual por Extenso',
            ],
        ];
    }

    /**
     * Get the creator of the template.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function headerLayout(): BelongsTo
    {
        return $this->belongsTo(PdfLayoutTemplate::class, 'header_layout_id');
    }

    public function footerLayout(): BelongsTo
    {
        return $this->belongsTo(PdfLayoutTemplate::class, 'footer_layout_id');
    }

    /**
     * Get generated documents from this template.
     */
    public function generatedDocuments(): HasMany
    {
        return $this->hasMany(GeneratedDocument::class, 'template_id');
    }

    /**
     * Scope for active templates.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope by type.
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Generate document with variables replaced.
     */
    public function generateDocument(array $variables, ?Model $documentable = null): GeneratedDocument
    {
        $content = $this->content;

        // Replace all variables
        foreach ($variables as $key => $value) {
            $content = str_replace($key, $value ?? '', $content);
        }

        // Create generated document
        return GeneratedDocument::create([
            'template_id' => $this->id,
            'documentable_type' => $documentable ? get_class($documentable) : null,
            'documentable_id' => $documentable?->id,
            'title' => $this->name.' - '.now()->format('d/m/Y'),
            'content' => $content,
            'variables_used' => $variables,
            'generated_by' => Auth::id(),
        ]);
    }
}
