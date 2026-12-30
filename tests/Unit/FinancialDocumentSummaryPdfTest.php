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

        $output = Pdf::loadHTML($html)->setPaper('a4')->setOption(['isRemoteEnabled' => false])->output();
        $this->assertStringStartsWith('%PDF-', $output);
        $this->assertGreaterThan(1500, strlen($output));
    }

    public function test_show_view_contains_campo_bottom_sheets_and_pdf_actions(): void
    {
        $source = file_get_contents(resource_path('views/financial-documents/show.blade.php'));

        $this->assertStringContainsString('sheet-grip', $source);
        $this->assertStringContainsString('version-banner is-equivalent', $source);
        $this->assertStringContainsString('version-banner is-obsolete', $source);
        $this->assertStringContainsString('data-open-pdf-document', $source);
        $this->assertStringContainsString('data-print-document', $source);
        $this->assertStringContainsString('data-back-close', $source);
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
        $this->assertStringNotContainsString('#4f46e5', $pagination);
    }
}
