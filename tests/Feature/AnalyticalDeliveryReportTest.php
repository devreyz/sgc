<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Services\Accounting\ConabPrecisionSimulation;
use App\Services\SecretarySystemPdfSample;
use App\Services\TemplatedPdfService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsDeliveryReportSchema;
use Tests\TestCase;

class AnalyticalDeliveryReportTest extends TestCase
{
    use BuildsDeliveryReportSchema;

    public function test_period_report_consolidates_projects_and_preserves_customer_and_product_boundaries(): void
    {
        $this->buildDeliveryReportSchema();
        $this->duplicate('sales_projects', 10, ['id' => 11, 'title' => 'PNAE 2026', 'type' => 'pnae']);
        $this->duplicate('products', 50, ['id' => 51, 'name' => 'Alface', 'unit' => 'un']);
        $this->duplicate('associates', 30, ['id' => 31, 'user_id' => 101]);
        DB::table('tenant_user')->insert(['tenant_id' => 1, 'user_id' => 101, 'tenant_name' => 'João Local']);
        $this->duplicate('production_deliveries', 90, ['id' => 101, 'sales_project_id' => 11, 'delivery_date' => '2026-09-30']);
        $this->duplicate('production_deliveries', 91, [
            'id' => 102, 'sales_project_id' => 11, 'parent_delivery_id' => 101, 'delivery_date' => '2026-09-30',
            'quantity' => 10.0001, 'unit_price' => 7, 'admin_fee_amount' => 3, 'net_value' => 67.0007,
        ]);
        $this->duplicate('production_deliveries', 90, ['id' => 103, 'associate_id' => 31, 'product_id' => 51]);
        $this->duplicate('production_deliveries', 91, [
            'id' => 104, 'associate_id' => 31, 'product_id' => 51, 'parent_delivery_id' => 103,
            'quantity' => 2, 'unit_price' => 3, 'admin_fee_amount' => 0, 'net_value' => 6,
        ]);
        $this->duplicate('production_deliveries', 91, ['id' => 105, 'delivery_date' => '2026-10-01']);
        $this->duplicate('production_deliveries', 91, ['id' => 106, 'deleted_at' => now()]);
        $this->duplicate('production_deliveries', 91, ['id' => 107, 'status' => 'pending']);
        $this->duplicate('production_deliveries', 91, ['id' => 108, 'parent_delivery_id' => 99]);
        $this->duplicate('customers', 80, ['id' => 82, 'tenant_id' => 2, 'name' => 'Cliente externo']);
        $this->duplicate('production_deliveries', 91, ['id' => 109, 'customer_id' => 82]);
        $this->duplicate('production_deliveries', 91, ['id' => 110, 'tenant_id' => 2]);
        $this->duplicate('sales_projects', 10, ['id' => 12, 'title' => 'Projeto excluído', 'deleted_at' => now()]);
        $this->duplicate('customers', 80, ['id' => 83, 'name' => 'Cliente do projeto excluído']);
        $this->duplicate('production_deliveries', 90, ['id' => 111, 'sales_project_id' => 12]);
        $this->duplicate('production_deliveries', 91, ['id' => 112, 'sales_project_id' => 12, 'parent_delivery_id' => 111, 'customer_id' => 83]);
        $this->duplicate('production_deliveries', 91, [
            'id' => 113, 'quantity' => 20, 'unit_price' => 4, 'admin_fee_amount' => 5, 'net_value' => 75,
        ]);
        DB::table('production_deliveries')->where('id', 91)->update([
            'quantity' => 20, 'unit_price' => 6, 'admin_fee_amount' => 5, 'net_value' => 115,
        ]);

        $service = app(AnalyticalDeliveryReport::class);
        $projects = SalesProject::withoutGlobalScopes()->whereIn('id', [10, 11, 12])->orderBy('id')->get();
        $filters = ['date_from' => '2026-08-01', 'date_to' => '2026-09-30', 'grouping' => 'customer'];
        $report = $service->build(1, $projects, $filters);

        $this->assertSame(['Escola A', 'Escola B'], $report['groups']->pluck('name')->all());
        $school = $report['groups']->first();
        $this->assertSame(['João Local', 'Maria Local'], $school['sections']->pluck('name')->all());
        $line = $school['sections']->last()['rows']->sole();
        $this->assertSame('50.0001', $line['quantity']);
        $this->assertSame('270.00', $line['gross']);
        $this->assertNull($line['unit_price']);
        $this->assertSame([10 => 'PAA 2026', 11 => 'PNAE 2026'], $line['projects']);
        $this->assertSame('2026-08-01', $line['date_from']);
        $this->assertSame('2026-09-30', $line['date_to']);
        $this->assertSame('70.0001', $report['totals']['quantity']['kg']['value']);
        $this->assertSame('2.0000', $report['totals']['quantity']['un']['value']);
        $this->assertSame('396.00', $report['totals']['gross']);
        $this->assertSame('18.00', $report['totals']['fees']);
        $this->assertSame('378.00', $report['totals']['net']);
        $this->assertSame('SGC_STANDARD', $report['precision_policy']['profile']);
        $this->assertArrayNotHasKey('project_type', $report['precision_policy']);
        $this->assertSame('paa', $report['project_precision_policies'][10]['project_type']);
        $this->assertSame('pnae', $report['project_precision_policies'][11]['project_type']);
        $this->assertSame(5, $report['totals']['count']);
        $this->assertSame('70.0001', $report['products']->firstWhere('name', 'Banana')['totals']['quantity']['kg']['value']);

        $member = $service->build(1, $projects, array_replace($filters, [
            'grouping' => 'associate', 'associate_id' => 30, 'organization_id' => 70,
        ]));
        $this->assertSame('Maria Local', $member['groups']->sole()['name']);
        $this->assertSame('Banana', $member['groups']->sole()['sections']->sole()['name']);
        $this->assertSame('390.00', $member['totals']['gross']);
        $this->assertSame('PM', $member['context']['Organização compradora']);
        $this->assertSame('120.00', $service->build(1, $projects, $filters + ['customer_id' => 81])['totals']['gross']);
        $this->assertSame('PAA 2026 · PNAE 2026', $report['context']['Projetos com distribuições']);
        $this->assertSame([80 => 'Escola A', 81 => 'Escola B'], $service->options(1, [10, 11, 12, 20])['customers']->all());
        $singleProject = $service->build(1, $projects->where('id', 10), $filters + ['customer_id' => 80, 'associate_id' => 30]);
        $this->assertNull($singleProject['groups']->sole()['sections']->sole()['rows']->sole()['unit_price']);
    }

    public function test_totals_round_the_exact_group_and_expose_the_sum_of_displayed_lines(): void
    {
        $this->buildDeliveryReportSchema();
        DB::table('production_deliveries')->whereIn('id', [91, 92])->update([
            'quantity' => '1.0000', 'unit_price' => '10.0040', 'net_value' => '10.0040', 'admin_fee_amount' => '0.0000',
        ]);

        $report = app(AnalyticalDeliveryReport::class)->build(
            1,
            SalesProject::withoutGlobalScopes()->whereIn('id', [10, 20])->get(),
            ['date_from' => '2026-08-01', 'date_to' => '2026-08-31', 'grouping' => 'customer'],
        );

        $this->assertSame('20.01', $report['totals']['gross']);
        $this->assertSame('20.00', $report['totals']['precision']['gross']['sum_of_rounded_lines']);
        $this->assertSame('0.01', $report['totals']['precision']['gross']['difference']);
        $this->assertSame(2, $report['totals']['count']);
        $this->assertDatabaseHas('production_deliveries', ['id' => 91, 'unit_price' => '10.0040']);
    }

    public function test_system_template_preview_respects_column_choices_and_uses_landscape_by_default(): void
    {
        $this->buildDeliveryReportSchema();
        $tenant = Tenant::query()->findOrFail(1);
        $definition = DocumentTemplate::systemDefinitionForView(AnalyticalDeliveryReport::VIEW);
        $data = app(SecretarySystemPdfSample::class)->data(AnalyticalDeliveryReport::KEY) + [
            'tenant' => $tenant,
            'title' => $definition['label'],
            'visible_sections' => ['detail', 'products'],
            'visible_columns' => ['quantity', 'gross'],
            'report_columns' => ['quantity'],
        ];
        $html = view(AnalyticalDeliveryReport::VIEW, $data)->render();
        $this->assertStringContainsString('20,000 kg', $html);
        $this->assertStringContainsString('Totais por produto', $html);
        $this->assertStringNotContainsString('R$ 60,00', $html);
        $this->assertStringNotContainsString('Projetos com distribuições', $html);
        $this->assertStringNotContainsString('analytics-organization">Organização de exemplo', $html);
        $withDestination = view(AnalyticalDeliveryReport::VIEW, array_replace($data, [
            'report_columns' => ['organization', 'dates', 'quantity'],
        ]))->render();
        $this->assertMatchesRegularExpression('/>Produto<.*>Datas<.*>Cliente \/ Organização<.*>Produtor<.*>Qtd\.</s', $withDestination);
        $this->assertMatchesRegularExpression('/Cliente de exemplo\s*<span class="analytics-organization">Organização de exemplo<\/span>/u', $withDestination);

        $pdfs = app(TemplatedPdfService::class);
        $pdf = $pdfs->generateSystemPdf(AnalyticalDeliveryReport::VIEW, $data);
        $this->assertStringStartsWith('%PDF-', $pdf->output());
        $canvas = $pdf->getDomPDF()->getCanvas();
        $this->assertGreaterThan($canvas->get_height(), $canvas->get_width());

        $template = new DocumentTemplate([
            'tenant_id' => $tenant->id,
            'template_category' => 'system',
            'system_template_key' => AnalyticalDeliveryReport::KEY,
            'paper_orientation' => 'portrait',
            'visible_sections' => ['detail'],
            'visible_columns' => ['quantity'],
            'table_scale' => 80,
        ]);
        $previewData = array_diff_key($data, array_flip(['report_columns', 'visible_sections', 'visible_columns']));
        $preview = $pdfs->generateSystemPdf(AnalyticalDeliveryReport::VIEW, $previewData, previewTemplate: $template);
        $this->assertStringStartsWith('%PDF-', $preview->output());
        $canvas = $preview->getDomPDF()->getCanvas();
        $this->assertGreaterThan($canvas->get_width(), $canvas->get_height());
    }

    public function test_comparison_uses_only_the_scoped_official_distributions_and_keeps_sgc_effective(): void
    {
        $this->buildDeliveryReportSchema();
        config(['financial_precision.conab_comparison_types' => [1 => ['paa_conab', 'paa']]]);
        $simulation = app(ConabPrecisionSimulation::class);

        try {
            $simulation->compareProject(1, 10, '2026-08-01', '2026-08-31', 80);
            $this->fail('O PAA genérico não pode herdar a comparação CONAB.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('project', $exception->errors());
        }

        DB::table('sales_projects')->whereIn('id', [10, 20])->update(['type' => 'paa_conab']);
        DB::table('production_deliveries')->where('id', 91)->update(['quantity' => '116.2500', 'unit_price' => '37.4200']);
        DB::table('production_deliveries')->where('id', 90)->update(['quantity' => '200.0000']);
        $result = $simulation->compareProject(1, 10, '2026-08-01', '2026-08-31', 80);

        $this->assertSame(1, $result['scope']['distribution_count']);
        $this->assertSame('SGC_STANDARD', $result['standard_policy']['profile']);
        $this->assertSame('EXPERIMENTAL', $result['comparison_profile']['status']);
        $this->assertSame('4350.08', $result['total']['standard']);
        $this->assertSame('4350.07', $result['total']['candidates']['CONAB_H06']['amount']);
        $this->assertSame('4350.07', $result['total']['candidates']['CONAB_H07']['amount']);
        $this->assertSame('-0.01', $result['products'][50]['candidates']['CONAB_H07']['difference']);
        config(['financial_precision.conab_approvals' => [1 => ['paa_conab' => [
            'profile' => 'CONAB_H06', 'effective_from' => '2000-01-01', 'approval_reference' => 'Teste de integração',
        ]]]]);
        $project = SalesProject::withoutGlobalScopes()->findOrFail(10);
        $report = app(AnalyticalDeliveryReport::class)->build(1, collect([$project]), [
            'date_from' => '2026-08-01', 'date_to' => '2026-08-31', 'customer_id' => 80, 'grouping' => 'customer',
        ]);
        $this->assertSame('CONAB_H06', $report['precision_policy']['profile']);
        $this->assertSame('4350.07', $report['totals']['gross']);
        $this->assertSame('4350.07500000', $report['totals']['precision']['gross']['mathematical_gross']);
        $result = $simulation->compareProject(1, 10, '2026-08-01', '2026-08-31', 80);
        $this->assertSame(['CONAB_H06'], array_keys($result['total']['candidates']));
        $this->assertDatabaseHas('production_deliveries', ['id' => 91, 'unit_price' => '37.4200', 'quantity' => '116.2500']);
        $this->expectException(ValidationException::class);
        $simulation->compareProject(2, 20, '2026-08-01', '2026-08-31');
    }

    private function duplicate(string $table, int $id, array $changes): void
    {
        $row = (array) DB::table($table)->where('id', $id)->first();
        DB::table($table)->insert(array_replace($row, $changes));
    }
}
