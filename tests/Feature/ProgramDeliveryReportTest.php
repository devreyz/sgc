<?php

namespace Tests\Feature;

use App\Models\SalesProject;
use App\Models\Tenant;
use App\Models\GeneratedDocument;
use App\Models\User;
use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Services\Documents\CprDeliveryImport;
use App\Services\Documents\InvoiceXmlImport;
use App\Services\Documents\ProgramDeliveryReport;
use App\Services\TemplatedPdfService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsDeliveryReportSchema;
use Tests\TestCase;

class ProgramDeliveryReportTest extends TestCase
{
    use BuildsDeliveryReportSchema;

    public function test_pre_transmission_and_cpr_compare_the_same_approved_gross_amounts(): void
    {
        $this->buildDeliveryReportSchema();
        Schema::table('associates', fn (Blueprint $table) => $table->string('nickname')->nullable());
        DB::table('associates')->where('id', 30)->update(['cpf_cnpj' => '529.982.247-25']);
        $project = SalesProject::withoutGlobalScopes()->findOrFail(10);
        $filters = ['date_from' => '2026-08-01', 'date_to' => '2026-08-01', 'grouping' => 'associate'];
        $report = app(ProgramDeliveryReport::class)->build($project, $filters);
        $analytics = app(AnalyticalDeliveryReport::class)->build(1, collect([$project]), $filters);
        $this->assertSame($analytics['totals']['gross'], $report['total']);
        $this->assertSame('320.00', $report['total']);
        $this->assertSame([91], $report['members'][0]['rows'][0]['distribution_ids']);

        $importer = app(CprDeliveryImport::class);
        $parsed = $importer->parse(<<<'TXT'
        RELATÓRIO DE ENTREGA CPR
        MG/0000/00/0000
        Código da Entrega
        000.000.000.00 0
        Razão Social                                CNPJ
        ORGANIZAÇÃO DE TESTE                        00.000.000/0000-00
        Valor Total da Entrega     R$ 320,00
        Nome do Beneficiário Fornecedor (Agricultor)       CPF
        Maria Teste                                        529.982.247-25
        Produto              U.C.         Qtde Entregue      Valor Unitário    Valor Total
        BANANA               1 kg         40,0000            5,0000            200,00
        BANANA               1 kg         20,0000            6,0000            120,00
        TXT);
        $results = $importer->compare($report, $parsed, '00.000.000/0000-00', 'MG/0000/00/0000');
        $this->assertSame(['matched', 'matched'], array_column($results, 'status'));
        $parsed['rows'][0]['gross'] = '199.00';
        $parsed['rows'][1]['gross'] = '121.00';
        $this->assertSame(['divergent', 'divergent'], array_column(
            $importer->compare($report, $parsed, '00.000.000/0000-00', 'MG/0000/00/0000'), 'status',
        ));

        $invoiceImporter = app(InvoiceXmlImport::class);
        $invoice = $invoiceImporter->parse($this->invoiceXml());
        $this->assertSame('12', $invoice['number']);
        $this->assertSame(['matched', 'matched'], array_column($invoiceImporter->compare($report, $invoice, '00.000.000/0000-00'), 'status'));

        $pdf = app(TemplatedPdfService::class)->generateSystemPdf(ProgramDeliveryReport::VIEW, [
            'tenant' => Tenant::findOrFail(1), 'report' => $report,
        ])->output();
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_program_document_uses_the_homologated_profile_for_its_scope(): void
    {
        $this->buildDeliveryReportSchema();
        Schema::table('associates', fn (Blueprint $table) => $table->string('nickname')->nullable());
        DB::table('associates')->where('id', 30)->update(['cpf_cnpj' => '529.982.247-25']);
        DB::table('sales_projects')->where('id', 10)->update(['type' => 'paa_conab']);
        DB::table('production_deliveries')->where('id', 91)->update(['quantity' => '116.2500', 'unit_price' => '37.4200']);
        DB::table('production_deliveries')->where('id', 92)->update(['delivery_date' => '2026-08-02']);
        config(['financial_precision.conab_approvals' => [1 => ['paa_conab' => [
            'profile' => 'CONAB_H07', 'effective_from' => '2000-01-01', 'approval_reference' => 'Teste de integração',
        ]]]]);
        $project = SalesProject::withoutGlobalScopes()->findOrFail(10);
        $report = app(ProgramDeliveryReport::class)->build($project, ['date_from' => '2026-08-01', 'date_to' => '2026-08-01']);

        $this->assertTrue(ProgramDeliveryReport::isPaa($project));
        $this->assertSame('CONAB_H07', $report['precision_policy']['profile']);
        $this->assertSame('4350.07', $report['total']);
        $this->assertSame('4350.07500000', $report['members'][0]['rows'][0]['exact_amount']);
    }

    public function test_cpr_import_rejects_an_unrecognized_document(): void
    {
        $this->expectException(ValidationException::class);
        app(CprDeliveryImport::class)->parse('Documento sem dados estruturados.');
    }

    public function test_invoice_import_rejects_a_document_with_entity_declarations(): void
    {
        $this->expectException(ValidationException::class);
        app(InvoiceXmlImport::class)->parse('<!DOCTYPE nfeProc [<!ENTITY test "content">]><nfeProc/>');
    }

    public function test_issued_report_is_pinned_idempotent_and_private_to_the_project_tenant(): void
    {
        $this->buildDeliveryReportSchema();
        Schema::table('associates', fn (Blueprint $table) => $table->string('nickname')->nullable());
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('slug')->nullable();
            $table->string('cnpj')->nullable();
            $table->boolean('active')->default(true);
        });
        Schema::table('tenant_user', function (Blueprint $table): void {
            $table->boolean('status')->default(true);
            $table->boolean('is_admin')->default(true);
            $table->json('roles')->nullable();
            $table->string('tenant_password')->nullable();
        });
        Schema::create('generated_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('documentable_id');
            $table->string('documentable_type');
            $table->string('title');
            $table->string('status');
            $table->longText('content');
            $table->unsignedBigInteger('generated_by');
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->json('variables_used');
            $table->json('document_settings');
            $table->timestamps();
            $table->softDeletes();
        });
        (require database_path('migrations/2024_01_01_000026_create_activity_log_table.php'))->up();
        (require database_path('migrations/2026_02_18_000002_add_tenant_id_to_activity_log.php'))->up();
        (require database_path('migrations/2024_01_01_000027_create_permission_table.php'))->up();
        \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
        (require database_path('migrations/2026_08_20_000001_register_accounting_portal_permissions.php'))->up();
        DB::table('tenants')->where('id', 1)->update(['slug' => 'tenant-a', 'cnpj' => '00.000.000/0000-00']);
        DB::table('tenants')->where('id', 2)->update(['slug' => 'tenant-b']);
        DB::table('associates')->where('id', 30)->update(['cpf_cnpj' => '529.982.247-25']);
        Storage::fake('local');

        $user = (new User)->forceFill(['id' => 100, 'status' => true])->setRelation('roles', collect());
        $this->actingAs($user);

        $scope = ['project_id' => 10, 'date_from' => '2026-08-01', 'date_to' => '2026-08-01', 'issue' => 1];
        $base = '/tenant-a/accounting/program-documents';
        $this->post($base.'/report', $scope)->assertRedirect($base.'/1/file');
        $this->post($base.'/report', $scope)->assertRedirect($base.'/1/file');
        $this->assertDatabaseCount('generated_documents', 1);
        $record = GeneratedDocument::query()->findOrFail(1);
        $this->assertSame('320.00', $record->fresh()->variables_used['report']['total']);
        $this->assertSame($record->document_settings['sha256'], hash('sha256', Storage::disk('local')->get($record->document_settings['file'])));
        $this->get($base.'/1/file')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/tenant-b/accounting/program-documents/1/file')->assertNotFound();
        $this->post('/tenant-b/accounting/program-documents/report', $scope)->assertNotFound();

        $upload = UploadedFile::fake()->createWithContent('nota.xml', $this->invoiceXml('BANANA REFERÊNCIA EXTERNA'));
        $this->post($base.'/invoice', $scope + ['xml' => $upload])->assertRedirect($base.'/2/review');
        $this->get($base.'/2/review')->assertOk()->assertSee('Relacionar produto');
        $this->post($base.'/2/approve')->assertConflict();
        $this->post($base.'/2/product-mappings', ['external_row' => 0, 'product_id' => 60, 'reason' => 'Produto de outra organização'])->assertUnprocessable();
        $this->post($base.'/2/product-mappings', ['external_row' => 0, 'product_id' => 50, 'reason' => 'Código confirmado com a nota'])->assertRedirect();
        $this->post($base.'/2/approve')->assertRedirect();
        $review = GeneratedDocument::query()->findOrFail(2);
        $this->assertSame('approved', $review->status);
        $this->assertSame('BANANA REFERÊNCIA EXTERNA', $review->variables_used['external']['rows'][0]['product']);
        $this->get($base.'/2/file')->assertOk()->assertHeader('Content-Type', 'application/xml');
        if (class_exists(\ZipArchive::class)) {
            $download = $this->post($base.'/dossier', ['documents' => [1, 2]])->assertOk()->assertDownload('dossie-fornecimento.zip');
            $path = $download->baseResponse->getFile()->getPathname();
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            try {
                $entries = json_decode($zip->getFromName('manifesto.json'), true, flags: JSON_THROW_ON_ERROR)['documentos'];
                $this->assertSame(['issued', 'approved'], array_column($entries, 'status'));
                $this->assertSame($this->invoiceXml('BANANA REFERÊNCIA EXTERNA'), $zip->getFromName($entries[1]['arquivo']));
            } finally {
                $zip->close();
                unlink($path);
            }
            $this->post('/tenant-b/accounting/program-documents/dossier', ['documents' => [1, 2]])->assertNotFound();
        }
        $this->post($base.'/2/cancel', ['reason' => 'Nota substituída'])->assertRedirect();
        $this->assertSame('cancelled', $review->fresh()->status);
        $this->get('/tenant-b/accounting/program-documents/2/review')->assertNotFound();

        DB::table('production_deliveries')->where('id', 91)->update(['quantity' => 10]);
        $this->assertSame('320.00', $record->fresh()->variables_used['report']['total']);
    }

    private function invoiceXml(string $product = 'Banana'): string
    {
        $key = str_repeat('1', 44);
        return <<<XML
        <nfeProc xmlns="http://www.portalfiscal.inf.br/nfe">
            <NFe><infNFe Id="NFe{$key}">
                <ide><nNF>12</nNF><serie>1</serie><dhEmi>2026-08-01T10:00:00-03:00</dhEmi></ide>
                <emit><CNPJ>00000000000000</CNPJ><xNome>Organização</xNome></emit>
                <dest><CNPJ>11111111111111</CNPJ><xNome>Destinatário</xNome></dest>
                <det nItem="1"><prod><cProd>1</cProd><xProd>{$product}</xProd><uCom>KG</uCom><qCom>40.0000</qCom><vUnCom>5.0000000000</vUnCom><vProd>200.00</vProd></prod></det>
                <det nItem="2"><prod><cProd>1</cProd><xProd>{$product}</xProd><uCom>KG</uCom><qCom>20.0000</qCom><vUnCom>6.0000000000</vUnCom><vProd>120.00</vProd></prod></det>
                <total><ICMSTot><vProd>320.00</vProd><vNF>320.00</vNF></ICMSTot></total>
            </infNFe></NFe>
            <protNFe><infProt><chNFe>{$key}</chNFe><nProt>111111111111111</nProt><cStat>100</cStat></infProt></protNFe>
        </nfeProc>
        XML;
    }
}
