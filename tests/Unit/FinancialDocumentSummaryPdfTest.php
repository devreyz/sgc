<?php

namespace Tests\Unit;

use App\Models\FinancialCheckInstrument;
use App\Models\FinancialDocumentIdentity;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FinancialDocumentSummaryPdfTest extends TestCase
{
    public function test_controller_uses_dedicated_summary_pdf_view_and_loads_tenant_branding(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/FinancialDocumentController.php'));

        $this->assertStringContainsString("Pdf::loadView('financial-documents.summary-pdf'", $controller);
        $this->assertStringNotContainsString("Pdf::loadView('pdf.financial-document-summary'", $controller);
        $this->assertStringContainsString('MemberCardPdf::class)->logo($tenant)', $controller);
        $this->assertStringContainsString("'methodLabels' => \$methodLabels", $controller);
    }

    public function test_summary_pdf_renders_valid_pdf_with_campo_identity_kpis_checks_and_payments(): void
    {
        $tenant = new Tenant([
            'name' => 'Associação Comunitária Teste',
            'legal_name' => 'Associação Comunitária Teste LTDA',
            'cnpj' => '12.345.678/0001-90',
            'city' => 'Miravânia',
            'state' => 'MG',
            'phone' => '(38) 99999-0000',
            'email' => 'contato@teste.org.br',
        ]);

        $check = new FinancialCheckInstrument([
            'check_number' => '000412',
            'bank_name' => 'Banco do Brasil',
            'account_reference' => 'Ag. 1234 / CC 56789-0',
            'amount' => 447.25,
            'status' => 'issued',
            'issue_date' => '2026-12-28',
            'expected_delivery_date' => '2026-12-31',
        ]);

        $payment = (object) [
            'amount' => 1000.00,
            'payment_date' => '2026-12-29',
            'payment_method' => 'pix',
            'document_number' => 'E2E-123456',
            'notes' => 'Liquidação parcial via PIX',
            'paymentEvent' => null,
        ];

        $documentView = [
            'reference' => 'CP-TEST123456',
            'number' => '0144/2026',
            'kind' => 'Pagamento ao membro',
            'party' => 'Maria da Conceição Ferreira',
            'project' => 'PNAE - AGOSTO 2026',
            'issued_at' => Carbon::create(2026, 12, 29, 10, 30),
            'revision' => 1,
            'is_current' => true,
            'is_equivalent_to_current' => false,
            'invalidation_reason' => null,
            'human_status' => 'Parcialmente pago',
            'tone' => 'warning',
            'total' => 1447.25,
            'paid' => 1000.00,
            'balance' => 447.25,
            'checks' => collect([$check]),
            'pending_check' => $check,
            'payments' => collect([$payment]),
        ];

        // 1x1 transparent PNG data URI (safe offline test image for DomPDF)
        $qrDataUri = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $html = view('financial-documents.summary-pdf', [
            'documentView' => $documentView,
            'tenant' => $tenant,
            'logoDataUri' => null,
            'qrDataUri' => $qrDataUri,
            'verificationUrl' => 'https://sgc.example.test/comprovantes/CP-TEST123456',
            'generatedAt' => Carbon::create(2026, 12, 30, 11, 45),
            'methodLabels' => ['pix' => 'PIX'],
        ])->render();

        $this->assertStringContainsString('Associação Comunitária Teste', $html);
        $this->assertStringContainsString('12.345.678/0001-90', $html);
        $this->assertStringContainsString('1.447,25', $html);
        $this->assertStringContainsString('1.000,00', $html);
        $this->assertStringContainsString('447,25', $html);
        $this->assertStringContainsString('69% liquidado', $html);
        $this->assertStringContainsString('Cheque pendente de entrega', $html);
        $this->assertStringContainsString('000412', $html);
        $this->assertStringContainsString('PIX', $html);
        $this->assertStringContainsString('Verificação digital de autenticidade', $html);
        $this->assertStringNotContainsString('Progresso de liquidação', $html);
        $this->assertStringNotContainsString('Montante do documento', $html);
        $this->assertStringNotContainsString('Identificação e origem', $html);

        $output = Pdf::loadHTML($html)->setPaper('a4')->setOption(['isRemoteEnabled' => false])->output();
        $this->assertStringStartsWith('%PDF-', $output);
        $this->assertGreaterThan(1500, strlen($output));
    }

    public function test_android_pdf_viewer_uses_distinct_folder_icon_for_files_button(): void
    {
        $folderIconPath = base_path('android/app/src/main/res/drawable/ic_pdf_folder.xml');
        $viewerPath = base_path('android/app/src/main/java/br/rzin/sgc/PdfViewerActivity.java');

        $this->assertFileExists($folderIconPath);
        $viewerSource = file_get_contents($viewerPath);
        $this->assertStringContainsString('actionButton("Arquivos", R.drawable.ic_pdf_folder, false)', $viewerSource);
        $this->assertStringNotContainsString('actionButton("Arquivos", R.drawable.ic_pdf_download, false)', $viewerSource);
    }

    public function test_show_view_contains_campo_bottom_sheets_and_pdf_actions(): void
    {
        $source = file_get_contents(resource_path('views/financial-documents/show.blade.php'));
        $uiKit = file_get_contents(resource_path('css/ui-kit.css'));
        $hub = file_get_contents(resource_path('views/hub.blade.php'));

        $this->assertStringContainsString('sheet-grip', $source);
        $this->assertStringNotContainsString('Via histórica equivalente à versão vigente', $source);
        $this->assertStringContainsString('version-banner is-obsolete', $source);
        $this->assertStringContainsString('.btn:hover:not(:disabled):not(.is-emerald)', $source);
        $this->assertStringContainsString('data-open-pdf-document', $source);
        $this->assertStringContainsString('data-print-document', $source);
        $this->assertStringContainsString('data-back-close', $source);

        $this->assertStringContainsString('.home-cal-grid', $uiKit);
        $this->assertStringContainsString('.home-view-toggle', $uiKit);
        $this->assertStringNotContainsString('.home-cal-grid{display:grid', $hub);
    }

    public function test_service_management_css_fixes_overlap_actions_and_hub_heroes(): void
    {
        $css = file_get_contents(resource_path('css/services-management.css'));
        $pagination = file_get_contents(resource_path('views/vendor/pagination/bento.blade.php'));

        $this->assertStringContainsString('max-height: none !important;', $css);
        $this->assertStringContainsString('white-space: nowrap;', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(auto-fit, minmax(66px, 1fr))', $css);
        $this->assertStringContainsString('.sg-orders .cm-heading', $css);
        $this->assertStringContainsString('.dossier-page > .ds-head', $css);
        $this->assertStringContainsString('.billing-workspace > header.billing-card', $css);
        $this->assertStringContainsString('.cm-operation-sheet', $css);
        $this->assertStringNotContainsString('#4f46e5', $pagination);
    }

    public function test_service_operation_sheets_use_campo_modal_without_heavy_backdrop_blur(): void
    {
        $actionDialogs = file_get_contents(resource_path('views/services/_order-action-dialogs.blade.php'));
        $indexView = file_get_contents(resource_path('views/services/management-index.blade.php'));
        $overlaysCss = file_get_contents(resource_path('css/campo-overlays.css'));
        $controlsCss = file_get_contents(resource_path('css/campo-ui-controls.css'));
        $showView = file_get_contents(resource_path('views/financial-documents/show.blade.php'));
        $gesturesJs = file_get_contents(resource_path('js/campo-sheet-gestures.js'));

        $this->assertStringContainsString('<x-campo-modal', $actionDialogs);
        $this->assertStringNotContainsString('<dialog', $actionDialogs);
        $this->assertStringContainsString('<x-campo-modal', $indexView);
        $this->assertStringNotContainsString('<dialog', $indexView);
        $this->assertStringContainsString('window.SgcOverlayManager?.open', $indexView);

        $this->assertStringNotContainsString('backdrop-filter: blur', $overlaysCss);
        $this->assertStringNotContainsString('backdrop-filter: blur', $controlsCss);
        $this->assertStringNotContainsString('backdrop-filter: blur', $showView);
        $this->assertStringNotContainsString('backdrop-filter', $gesturesJs);

        // Scroll lock apenas no <html> para preservar position: sticky do .app-header
        $this->assertStringContainsString("html.sgc-scroll-locked {\n    overflow: hidden !important;", $overlaysCss);
        $this->assertStringNotContainsString("html.sgc-scroll-locked,\nbody.sgc-scroll-locked", $overlaysCss);
        $this->assertStringContainsString('translate3d(0, 100%, 0)', $overlaysCss);
        $this->assertStringContainsString('backface-visibility: hidden;', $overlaysCss);

        $layout = file_get_contents(resource_path('views/layouts/campo.blade.php'));
        $this->assertStringContainsString('html.menu-open {', $layout);
        $this->assertStringNotContainsString('body.menu-open {', $layout);
        $this->assertStringContainsString("document.documentElement.classList.toggle('menu-open', open);", $layout);

        $this->assertStringContainsString('transform: translate3d(0, 0, 0);', $controlsCss);
        $this->assertStringContainsString('backface-visibility: hidden;', $controlsCss);
    }

    public function test_desktop_responsiveness_shell_hub_and_portals_are_configured(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/campo.blade.php'));
        $uiKit = file_get_contents(resource_path('css/ui-kit.css'));
        $portals = file_get_contents(resource_path('css/portals-theme.css'));
        $services = file_get_contents(resource_path('css/services-management.css'));

        $this->assertStringContainsString('--app-workspace-max: 1360px;', $layout);
        $this->assertStringContainsString('html[data-sidebar-compact="true"] { --app-sidebar-width: 88px; }', $layout);
        $this->assertStringContainsString('text-overflow: ellipsis;', $layout);
        $this->assertStringNotContainsString('max-width: none !important;', $layout);
        $this->assertStringContainsString('max-width: 1180px;', $uiKit);
        $this->assertStringContainsString('.campo-home--dashboard .home-quicktile', $uiKit);
        $this->assertStringContainsString('max-width: 1320px;', $portals);
        $this->assertStringContainsString('max-width: 1160px;', $portals);
        $this->assertStringContainsString('max-width: 1060px;', $portals);
        $this->assertStringContainsString('.delivery-campo .sgc-projects-grid', $portals);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr));', $services);

        $providerCss = file_get_contents(resource_path('css/services-portal.css'));
        $financeCss = file_get_contents(resource_path('views/finance/partials/styles.blade.php'));
        $this->assertStringContainsString('.orders-page .ow-history[data-order-view="cards"] .ow-cards:not([hidden])', $providerCss);
        $this->assertStringContainsString('max-width: 980px;', $providerCss);
        $this->assertStringContainsString('--theme-gradient-hero', $financeCss);
        $this->assertStringContainsString('max-width: 1320px;', $financeCss);
    }

    public function test_modified_blade_views_compile_to_valid_php_syntax(): void
    {
        $compiler = app('blade.compiler');
        $views = [
            'services._order-action-dialogs',
            'services.management-index',
            'services._order-details-form',
            'financial-documents.show',
            'financial-documents.summary-pdf',
            'hub',
            'layouts.campo',
            'layouts.security-public',
            'finance.dashboard',
            'finance.partials.styles',
            'associate.project-workspace',
            'associate.projects',
            'associate._campo',
            'product-prices.appearance',
            'product-prices.index',
            'product-prices.product-form',
            'product-prices.show',
            'product-prices.product-detail',
            'product-prices.compare',
            'product-prices.catalog',
            'product-prices.research',
            'product-prices.adjustment',
            'product-prices.import',
            'product-prices.studies',
            'product-prices.study',
            'product-prices.fiscal',
            'buyer._campo',
            'buyer.dashboard',
            'buyer.projects',
            'buyer.project-show',
            'buyer.request-create',
            'buyer.request-show',
            'buyer.report',
            'buyer.billings.index',
            'buyer.billings.show',
            'buyer.authorizations.index',
            'buyer.authorizations.show',
            'buyer.unit-checkin',
            'buyer.notifications',
            'buyer.authorizations.index',
            'delivery.buyer-limit-requests',
        ];

        foreach ($views as $viewName) {
            $path = view()->getFinder()->find($viewName);
            $compiled = $compiler->compileString(file_get_contents($path));
            $tmpFile = tempnam(sys_get_temp_dir(), 'blade_lint_');
            file_put_contents($tmpFile, $compiled);
            $output = [];
            $exitCode = 0;
            exec('php -l '.escapeshellarg($tmpFile).' 2>&1', $output, $exitCode);
            @unlink($tmpFile);
            $this->assertSame(0, $exitCode, "Blade parse error in {$viewName}: ".implode("\n", $output));
        }
    }
}
