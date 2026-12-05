<?php

namespace Tests\Unit;

use App\Filament\Resources\CustomerBillingReceiptResource;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Services\CustomerBillingProjectContextService;
use App\Services\CustomerBillingReceiptService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerBillingMultiProjectSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('customer_project_fees');
        Schema::create('customer_project_fees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->string('name');
            $table->string('receipt_column_name')->nullable();
            $table->string('type')->default('percentage');
            $table->string('nature')->default('discount');
            $table->decimal('value', 12, 4);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_customer_billing_uses_the_canonical_delivery_project_relationship(): void
    {
        $resource = file_get_contents(app_path('Filament/Resources/CustomerBillingReceiptResource.php'));
        $export = file_get_contents(app_path('Exports/CustomerBillingReceiptExport.php'));

        $this->assertStringContainsString("with(['salesProject:id,title'", $resource);
        $this->assertStringContainsString("with(['salesProject:id,title'", $export);
        $this->assertStringNotContainsString('$d->project', $resource);
        $this->assertStringNotContainsString('$d->project', $export);
        $this->assertSame('sales_project_id', (new ProductionDelivery)->salesProject()->getForeignKeyName());
    }

    public function test_it_calculates_each_project_with_its_own_customer_fees(): void
    {
        DB::table('customer_project_fees')->insert([
            $this->fee(1, 10, 'Taxa Janeiro', 10),
            $this->fee(2, 20, 'Taxa Fevereiro', 20),
        ]);

        $january = $this->project(10, 'PNAE Janeiro');
        $february = $this->project(20, 'PNAE Fevereiro');
        $distributions = collect([
            $this->distribution(100, 10, '2026-01-15'),
            $this->distribution(200, 20, '2026-02-15'),
        ]);

        $snapshot = app(CustomerBillingReceiptService::class)
            ->computeSnapshotForProjects($distributions, collect([$january, $february]));

        $this->assertSame(0, bccomp('200.00000000', $snapshot['total_gross'], 8));
        $this->assertSame(0, bccomp('30.00000000', $snapshot['total_fees'], 8));
        $this->assertSame(0, bccomp('170.00000000', $snapshot['total_net'], 8));
        $this->assertSame([10, 20], $snapshot['fee_snapshot']['project_ids']);
        $this->assertSame('2026-01-15', $snapshot['fee_snapshot']['project_snapshots']['10']['period_from']);
        $this->assertSame('2026-02-15', $snapshot['fee_snapshot']['project_snapshots']['20']['period_to']);
        $this->assertCount(2, $snapshot['fee_snapshot']['fees']);
    }

    public function test_it_consolidates_equal_product_unit_and_price_before_rounding_once(): void
    {
        $project = $this->project(10, 'Projeto de teste');
        $distributions = collect([1, 2, 3])->map(function (int $id): ProductionDelivery {
            $distribution = new ProductionDelivery;
            $distribution->setRawAttributes([
                'id' => $id,
                'tenant_id' => 1,
                'sales_project_id' => 10,
                'product_id' => 99,
                'quantity' => '0.3333',
                'unit_price' => '0.1000',
                'gross_value' => '0.0333',
                'delivery_date' => '2026-01-15',
                'status' => 'approved',
            ], true);

            return $distribution;
        });

        $snapshot = app(CustomerBillingReceiptService::class)->computeSnapshot($distributions, $project);
        $lines = $snapshot['fee_snapshot']['document_lines'];

        $this->assertCount(1, $lines);
        $this->assertSame('0.9999', $lines[0]['quantity']);
        $this->assertSame('0.10', $lines[0]['document_gross']);
        $this->assertSame('0.10', $lines[0]['document_amount']);
        $this->assertSame('0.10', $snapshot['total_net']);
        $this->assertSame('HALF_UP_PER_CONSOLIDATED_LINE', $snapshot['fee_snapshot']['rounding']);
    }

    public function test_partial_billings_keep_independent_approved_totals_and_capture_their_policy(): void
    {
        config(['financial_precision.conab_comparison_types' => [1 => ['paa_conab']]]);
        $project = $this->project(10, 'Teste');
        $project->type = 'paa_conab';
        $first = $this->pricedDistribution(1, '1', '10.004', 10);
        $second = $this->pricedDistribution(2, '1', '10.004', 10);
        $service = app(CustomerBillingReceiptService::class);
        $a = $service->computeSnapshot(collect([$first]), $project);
        $b = $service->computeSnapshot(collect([$second]), $project);

        self::assertSame('SGC_STANDARD', $a['fee_snapshot']['precision_policy']['profile']);
        self::assertSame('paa_conab', $a['fee_snapshot']['precision_policy']['project_type']);
        self::assertSame('20.00', bcadd($a['total_net'], $b['total_net'], 2));
        self::assertSame('20.01', $service->computeSnapshot(collect([$first, $second]), $project)['total_net']);
        config(['financial_precision.conab_comparison_types' => []]);
        self::assertSame($a, $service->computeSnapshot(collect([$first]), $project));
    }

    public function test_only_effective_tenant_approval_changes_new_document_amounts(): void
    {
        $project = $this->project(10, 'Teste');
        $project->type = 'paa_conab';
        $distribution = $this->pricedDistribution(1, '116.250', '37.4200', 10);
        DB::table('customer_project_fees')->insert($this->fee(1, 10, 'Taxa de teste', 10.0));
        $service = app(CustomerBillingReceiptService::class);
        $approval = ['profile' => 'CONAB_H07', 'effective_from' => '2099-01-01', 'approval_reference' => 'Homologação fictícia'];
        config(['financial_precision.conab_approvals' => [1 => ['paa_conab' => $approval]]]);
        $historical = $service->computeSnapshot(collect([$distribution]), $project);
        self::assertSame('4350.08', $historical['total_gross']);
        self::assertSame('3915.07', $historical['total_net']);

        $approval['effective_from'] = '2000-01-01';
        config(['financial_precision.conab_approvals' => [1 => ['paa_conab' => $approval]]]);
        $new = $service->computeSnapshot(collect([$distribution]), $project);
        self::assertSame('4350.07', $new['total_gross']);
        self::assertSame('435.01', $new['total_fees']);
        self::assertSame('3915.06', $new['total_net']);
        self::assertSame('CONAB_H07', $new['fee_snapshot']['precision_policy']['profile']);
        self::assertSame('Homologação fictícia', $new['fee_snapshot']['precision_policy']['approval_reference']);
        self::assertSame('3915.07', $historical['fee_snapshot']['document_lines'][0]['document_amount']);
        self::assertSame('116.2500', $distribution->quantity);
        self::assertSame('37.4200', $distribution->unit_price);

        $project->setRelation('fees', collect());
        $payable = app(\App\Services\AssociateReceiptService::class)->computeSnapshot(collect([$distribution]), $project);
        self::assertSame('4350.0700', $payable['total_net']);
        self::assertSame('4350.07500000', $payable['fee_snapshot']['exact_totals']['gross']);
        self::assertSame('CONAB_H07', $payable['fee_snapshot']['precision_policy']['profile']);
        $summary = ['gross_value' => '4350.08', 'admin_fee' => '0.00', 'net_value' => '4350.08'];
        $preview = \App\Services\AssociateReceiptPresentation::applyFinancialTotals([
            'summary' => $summary, 'previewFinancialTotals' => $payable,
        ]);
        $approved = new \App\Models\AssociateReceipt;
        $approved->forceFill(['status' => 'pending_payment', 'total_gross' => $payable['total_gross'],
            'total_fees' => $payable['total_fees'], 'total_net' => $payable['total_net']]);
        $pdf = \App\Services\AssociateReceiptPresentation::applyFinancialTotals(['summary' => $summary, 'receipt' => $approved]);
        self::assertSame('4350.07', $preview['summary']['net_value']);
        self::assertSame($preview['summary'], $pdf['summary']);
        self::assertTrue($pdf['hasRoundingDivergence']);

        $project->type = 'paa';
        config(['financial_precision.conab_approvals' => [1 => ['paa' => $approval]]]);
        self::assertSame('4350.08', $service->computeSnapshot(collect([$distribution]), $project)['total_gross']);
    }

    public function test_it_keeps_different_prices_in_different_document_lines(): void
    {
        $project = $this->project(10, 'Projeto de teste');
        $first = $this->distribution(1, 10, '2026-01-15');
        $second = $this->distribution(2, 10, '2026-01-16');
        $second->setRawAttributes(array_merge($second->getAttributes(), ['unit_price' => '11.0000']), true);

        $snapshot = app(CustomerBillingReceiptService::class)->computeSnapshot(collect([$first, $second]), $project);

        $this->assertCount(2, $snapshot['fee_snapshot']['document_lines']);
        $this->assertSame(['10.0000', '11.0000'], collect($snapshot['fee_snapshot']['document_lines'])->pluck('unit_price')->all());
        $this->assertSame('210.00', $snapshot['total_net']);
    }

    public function test_required_financial_examples_use_half_up_only_after_consolidation(): void
    {
        $project = $this->project(10, 'Projeto de teste');
        $examples = [
            ['673.8770', '4.12000', '2776.37324000', '2776.37'],
            ['85.1500', '23.56000', '2006.13400000', '2006.13'],
            ['1', '5.5778', '5.57780000', '5.58'],
            ['1', '5.5721', '5.57210000', '5.57'],
        ];

        foreach ($examples as $index => [$quantity, $price, $raw, $document]) {
            $snapshot = app(CustomerBillingReceiptService::class)->computeSnapshot(
                collect([$this->pricedDistribution($index + 1, $quantity, $price, $index + 1)]),
                $project,
            );
            $line = $snapshot['fee_snapshot']['document_lines'][0];
            self::assertSame($raw, $line['raw_amount']);
            self::assertSame($document, $line['document_amount']);
        }
    }

    public function test_total_is_exact_sum_of_document_lines_and_ignores_producer_admin_fee(): void
    {
        $project = $this->project(10, 'Projeto de teste');
        $project->setRawAttributes(array_merge($project->getAttributes(), ['admin_fee_percentage' => '37.5000']), true);
        $snapshot = app(CustomerBillingReceiptService::class)->computeSnapshot(collect([
            $this->pricedDistribution(1, '673.8770', '4.12000', 99),
            $this->pricedDistribution(2, '85.1500', '23.56000', 100),
        ]), $project);
        $sum = collect($snapshot['fee_snapshot']['document_lines'])->reduce(
            fn (string $total, array $line): string => bcadd($total, $line['document_amount'], 2),
            '0.00',
        );

        self::assertSame('0.00', $snapshot['total_fees']);
        self::assertSame('4782.50', $sum);
        self::assertSame($sum, $snapshot['total_net']);
    }

    public function test_manual_organization_draft_builds_pdf_rows_and_totals_from_selected_distributions(): void
    {
        $project = $this->project(10, 'PNAE Agosto');
        $customer = new Customer;
        $customer->setRawAttributes(['id' => 50, 'tenant_id' => 1, 'name' => 'Escola Central'], true);
        $product = new Product;
        $product->setRawAttributes(['id' => 99, 'tenant_id' => 1, 'name' => 'Banana', 'unit' => 'kg'], true);
        $distribution = $this->distribution(102, 10, '2026-08-18');
        $distribution->setRawAttributes(array_merge($distribution->getAttributes(), [
            'parent_delivery_id' => 101,
            'customer_id' => 50,
            'product_id' => 99,
        ]), true);
        $distribution->setRelation('customer', $customer);
        $distribution->setRelation('product', $product);
        $receipt = new CustomerBillingReceipt([
            'tenant_id' => 1,
            'sales_project_id' => 10,
            'organization_id' => 5,
            'status' => 'draft',
            'total_gross' => 0,
            'total_fees' => 0,
            'total_net' => 0,
            'delivery_ids' => [102],
        ]);

        $data = CustomerBillingReceiptResource::buildOrganizationReportData(
            collect([$distribution]),
            $receipt,
            null,
            $project,
            new Organization(['name' => 'Prefeitura']),
            collect([$project]),
            ['unit_price', 'gross', 'net'],
        );

        self::assertCount(1, $data['priceGroups']);
        self::assertCount(1, $data['priceGroups'][0]['table']);
        self::assertSame('Banana', $data['priceGroups'][0]['table'][0]['product']);
        self::assertSame('10', $data['priceGroups'][0]['table'][0]['total_qty']);
        self::assertSame(100.0, $data['totalGross']);
        self::assertSame(100.0, $data['totalNet']);
    }

    public function test_manual_customer_draft_ignores_stale_zero_totals_when_building_pdf(): void
    {
        $project = $this->project(10, 'PNAE Agosto');
        $product = new Product;
        $product->setRawAttributes(['id' => 99, 'tenant_id' => 1, 'name' => 'Banana', 'unit' => 'kg'], true);
        $distribution = $this->distribution(102, 10, '2026-08-18');
        $distribution->setRawAttributes(array_merge($distribution->getAttributes(), ['product_id' => 99]), true);
        $distribution->setRelation('product', $product);
        $receipt = new CustomerBillingReceipt([
            'tenant_id' => 1,
            'sales_project_id' => 10,
            'customer_id' => 50,
            'status' => 'draft',
            'total_gross' => 0,
            'total_fees' => 0,
            'total_net' => 0,
            'delivery_ids' => [102],
        ]);

        $data = CustomerBillingReceiptResource::buildCustomerReceiptData(
            collect([$distribution]),
            $receipt,
            null,
            $project,
            new Customer(['name' => 'Escola Central']),
            collect([$project]),
            ['unit_price', 'gross', 'net'],
        );

        self::assertCount(1, $data['productRows']);
        self::assertCount(1, $data['projectGroups']);
        self::assertSame(100.0, $data['totalGross']);
        self::assertSame(100.0, $data['totalNet']);
    }

    public function test_customer_pdf_can_group_equal_products_by_delivery_date_without_changing_totals(): void
    {
        $project = $this->project(10, 'PNAE Agosto');
        $product = new Product;
        $product->setRawAttributes(['id' => 99, 'tenant_id' => 1, 'name' => 'Banana', 'unit' => 'kg'], true);
        $first = $this->distribution(101, 10, '2026-08-18');
        $second = $this->distribution(102, 10, '2026-08-18');
        $third = $this->distribution(103, 10, '2026-08-19');
        foreach ([$first, $second, $third] as $distribution) {
            $distribution->setRawAttributes(array_merge($distribution->getAttributes(), ['product_id' => 99]), true);
            $distribution->setRelation('product', $product);
        }
        $second->quantity = 5;
        $second->gross_value = 50;
        $third->quantity = 7;
        $third->gross_value = 70;
        $receipt = new CustomerBillingReceipt([
            'tenant_id' => 1,
            'sales_project_id' => 10,
            'customer_id' => 50,
            'status' => 'draft',
            'delivery_ids' => [101, 102, 103],
        ]);

        $data = CustomerBillingReceiptResource::buildCustomerReceiptData(
            collect([$first, $second, $third]),
            $receipt,
            null,
            $project,
            new Customer(['name' => 'Escola Central']),
            collect([$project]),
            ['delivery_date', 'unit_price', 'gross', 'net'],
        );

        self::assertCount(2, $data['productRows']);
        self::assertSame(['2026-08-18', '2026-08-19'], collect($data['productRows'])->pluck('delivery_date')->all());
        self::assertSame(['15', '7'], collect($data['productRows'])->pluck('quantity')->all());
        self::assertSame(220.0, $data['totalGross']);
        self::assertSame(220.0, $data['totalNet']);
        self::assertCount(1, $data['productTotals']);
        self::assertSame('22', $data['productTotals'][0]['quantity']);
        self::assertSame('220.00', $data['productTotals'][0]['gross']);
    }

    public function test_organization_pdf_groups_same_day_product_and_keeps_quantities_per_customer(): void
    {
        $project = $this->project(10, 'PNAE Agosto');
        $product = new Product;
        $product->setRawAttributes(['id' => 99, 'tenant_id' => 1, 'name' => 'Banana', 'unit' => 'kg'], true);
        $school = new Customer;
        $school->setRawAttributes(['id' => 50, 'tenant_id' => 1, 'name' => 'Escola Central'], true);
        $nursery = new Customer;
        $nursery->setRawAttributes(['id' => 51, 'tenant_id' => 1, 'name' => 'Creche Norte'], true);
        $rows = collect([
            [$this->distribution(101, 10, '2026-08-18'), $school, 10],
            [$this->distribution(102, 10, '2026-08-18'), $school, 5],
            [$this->distribution(103, 10, '2026-08-18'), $nursery, 7],
        ])->map(function (array $fixture) use ($product): ProductionDelivery {
            [$distribution, $customer, $quantity] = $fixture;
            $distribution->setRawAttributes(array_merge($distribution->getAttributes(), [
                'product_id' => 99,
                'customer_id' => $customer->id,
                'quantity' => $quantity,
                'gross_value' => $quantity * 10,
            ]), true);
            $distribution->setRelation('product', $product);
            $distribution->setRelation('customer', $customer);

            return $distribution;
        });
        $receipt = new CustomerBillingReceipt([
            'tenant_id' => 1,
            'sales_project_id' => 10,
            'organization_id' => 5,
            'status' => 'draft',
            'delivery_ids' => [101, 102, 103],
        ]);

        $data = CustomerBillingReceiptResource::buildOrganizationReportData(
            $rows,
            $receipt,
            null,
            $project,
            new Organization(['name' => 'Prefeitura']),
            collect([$project]),
            ['delivery_date', 'gross', 'net'],
        );

        self::assertCount(1, $data['priceGroups'][0]['table']);
        $line = $data['priceGroups'][0]['table'][0];
        self::assertSame('2026-08-18', $line['delivery_date']);
        self::assertSame('15.00000000', $line['by_customer'][50]);
        self::assertSame('7.00000000', $line['by_customer'][51]);
        self::assertSame('22', $line['total_qty']);
        self::assertSame('22', $data['productTotals'][0]['quantity']);
        self::assertSame(220.0, $data['totalNet']);
    }

    public function test_it_freezes_one_receipt_with_distributions_from_two_projects(): void
    {
        $this->createFreezeSchema();
        DB::table('sales_projects')->insert([
            $this->projectRow(10, 'PNAE Janeiro', '2026-01-01', '2026-01-31'),
            $this->projectRow(20, 'PNAE Fevereiro', '2026-02-01', '2026-02-28'),
        ]);
        DB::table('customers')->insert([
            'id' => 50, 'tenant_id' => 1, 'name' => 'Escola Central', 'status' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_billing_receipts')->insert([
            'id' => 70, 'tenant_id' => 1, 'sales_project_id' => 10, 'customer_id' => 50,
            'receipt_year' => 2026, 'receipt_number' => 1, 'issued_at' => '2026-03-01',
            'status' => 'draft', 'amount_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_billing_receipt_projects')->insert([
            $this->pivotRow(70, 10),
            $this->pivotRow(70, 20),
        ]);
        DB::table('production_deliveries')->insert([
            $this->deliveryRow(101, 10, null, null, '2026-01-15', 0, 0),
            $this->deliveryRow(102, 10, 101, 50, '2026-01-15', 10, 10),
            $this->deliveryRow(201, 20, null, null, '2026-02-15', 0, 0),
            $this->deliveryRow(202, 20, 201, 50, '2026-02-15', 5, 20),
        ]);

        $receipt = CustomerBillingReceipt::withoutGlobalScopes()->findOrFail(70);
        $anchor = SalesProject::withoutGlobalScopes()->findOrFail(10);
        $distributions = ProductionDelivery::withoutGlobalScopes()->whereIn('id', [102, 202])->get();
        app(CustomerBillingReceiptService::class)->freezeReceipt($receipt, $distributions, $anchor);

        $fresh = $receipt->fresh();
        $this->assertSame([10, 20], $fresh->projectIds());
        $this->assertSame('2026-01-15', $fresh->from_date->format('Y-m-d'));
        $this->assertSame('2026-02-15', $fresh->to_date->format('Y-m-d'));
        $this->assertSame(0, bccomp('200.0000', $fresh->total_gross, 4));
        $this->assertSame([70], ProductionDelivery::withoutGlobalScopes()->whereIn('id', [102, 202])
            ->pluck('billing_receipt_id')->unique()->values()->all());
    }

    public function test_it_rejects_projects_of_different_types(): void
    {
        $this->createFreezeSchema();
        DB::table('sales_projects')->insert([
            $this->projectRow(10, 'PNAE Janeiro', '2026-01-01', '2026-01-31'),
            array_merge($this->projectRow(20, 'PAA Fevereiro', '2026-02-01', '2026-02-28'), ['type' => 'paa']),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('mesmo tipo');

        app(CustomerBillingProjectContextService::class)->projects(1, [10, 20]);
    }

    public function test_discarding_a_draft_releases_every_currently_linked_distribution(): void
    {
        $this->createFreezeSchema();
        DB::table('sales_projects')->insert([
            $this->projectRow(10, 'PNAE Janeiro', '2026-01-01', '2026-01-31'),
            $this->projectRow(20, 'PNAE Fevereiro', '2026-02-01', '2026-02-28'),
        ]);
        DB::table('customers')->insert([
            'id' => 50, 'tenant_id' => 1, 'name' => 'Escola Central', 'status' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_billing_receipts')->insert([
            'id' => 70, 'tenant_id' => 1, 'sales_project_id' => 10, 'customer_id' => 50,
            'receipt_year' => 2026, 'receipt_number' => 1, 'issued_at' => '2026-03-01',
            // Simula um snapshot legado incompleto: a segunda distribuição só
            // existe no vínculo ativo billing_receipt_id.
            'delivery_ids' => json_encode([102]), 'status' => 'draft', 'amount_paid' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_billing_receipt_projects')->insert([
            $this->pivotRow(70, 10),
            $this->pivotRow(70, 20),
        ]);
        DB::table('production_deliveries')->insert([
            array_merge($this->deliveryRow(101, 10, null, null, '2026-01-15', 0, 0), ['billing_receipt_id' => null]),
            array_merge($this->deliveryRow(102, 10, 101, 50, '2026-01-15', 10, 10), ['billing_receipt_id' => 70]),
            array_merge($this->deliveryRow(201, 20, null, null, '2026-02-15', 0, 0), ['billing_receipt_id' => null]),
            array_merge($this->deliveryRow(202, 20, 201, 50, '2026-02-15', 5, 20), ['billing_receipt_id' => 70]),
        ]);

        app(CustomerBillingReceiptService::class)->discardDraftReceipt(
            CustomerBillingReceipt::withoutGlobalScopes()->findOrFail(70),
        );

        $this->assertDatabaseMissing('customer_billing_receipts', ['id' => 70]);
        $this->assertDatabaseMissing('customer_billing_receipt_projects', ['customer_billing_receipt_id' => 70]);
        $this->assertSame([null], ProductionDelivery::withoutGlobalScopes()
            ->whereIn('id', [102, 202])
            ->pluck('billing_receipt_id')->unique()->values()->all());
    }

    public function test_discarding_an_emitted_receipt_is_blocked_without_releasing_distributions(): void
    {
        $this->createFreezeSchema();
        DB::table('sales_projects')->insert($this->projectRow(10, 'PNAE Janeiro', '2026-01-01', '2026-01-31'));
        DB::table('customer_billing_receipts')->insert([
            'id' => 70, 'tenant_id' => 1, 'sales_project_id' => 10,
            'receipt_year' => 2026, 'receipt_number' => 1, 'issued_at' => '2026-03-01',
            'status' => 'pending_payment', 'amount_paid' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('production_deliveries')->insert([
            array_merge($this->deliveryRow(101, 10, null, null, '2026-01-15', 0, 0), ['billing_receipt_id' => null]),
            array_merge($this->deliveryRow(102, 10, 101, 50, '2026-01-15', 10, 10), ['billing_receipt_id' => 70]),
        ]);

        try {
            app(CustomerBillingReceiptService::class)->discardDraftReceipt(
                CustomerBillingReceipt::withoutGlobalScopes()->findOrFail(70),
            );
            $this->fail('Uma cobrança emitida não pode ser excluída.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('rascunho', $exception->getMessage());
        }

        $this->assertDatabaseHas('customer_billing_receipts', ['id' => 70]);
        $this->assertDatabaseHas('production_deliveries', ['id' => 102, 'billing_receipt_id' => 70]);
    }

    public function test_migration_backfills_the_primary_project_for_existing_receipts(): void
    {
        foreach (['customer_billing_receipt_projects', 'customer_billing_receipts', 'sales_projects', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('sales_projects', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('customer_billing_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id')->nullable();
        });
        DB::table('tenants')->insert(['id' => 1]);
        DB::table('sales_projects')->insert(['id' => 10]);
        DB::table('customer_billing_receipts')->insert(['id' => 70, 'tenant_id' => 1, 'sales_project_id' => 10]);

        // Simula o estado deixado pelo MySQL quando a criação da tabela foi
        // confirmada, mas uma FK falhou antes de a migration ser registrada.
        Schema::create('customer_billing_receipt_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_billing_receipt_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_09_02_000001_create_customer_billing_receipt_projects_table.php');
        $migration->up();

        $this->assertDatabaseHas('customer_billing_receipt_projects', [
            'tenant_id' => 1,
            'customer_billing_receipt_id' => 70,
            'sales_project_id' => 10,
        ]);
    }

    private function createFreezeSchema(): void
    {
        foreach (['customer_billing_receipt_projects', 'production_deliveries', 'customer_billing_receipts', 'customers', 'sales_projects'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('sales_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->string('type');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('admin_fee_percentage', 8, 4)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('customer_billing_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedSmallInteger('receipt_year');
            $table->unsignedInteger('receipt_number');
            $table->date('issued_at');
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('status');
            $table->decimal('total_gross', 14, 4)->nullable();
            $table->decimal('total_fees', 14, 4)->nullable();
            $table->decimal('total_net', 14, 4)->nullable();
            $table->json('fee_snapshot')->nullable();
            $table->json('delivery_ids')->nullable();
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('customer_billing_receipt_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_billing_receipt_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->timestamps();
            $table->unique(['customer_billing_receipt_id', 'sales_project_id']);
        });
        Schema::create('production_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedBigInteger('parent_delivery_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->date('delivery_date');
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_price', 12, 4);
            $table->decimal('gross_value', 14, 4)->nullable();
            $table->string('status');
            $table->unsignedBigInteger('billing_receipt_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function projectRow(int $id, string $title, string $start, string $end): array
    {
        return ['id' => $id, 'tenant_id' => 1, 'title' => $title, 'type' => 'pnae', 'start_date' => $start,
            'end_date' => $end, 'admin_fee_percentage' => 0, 'created_at' => now(), 'updated_at' => now()];
    }

    private function pivotRow(int $receiptId, int $projectId): array
    {
        return ['tenant_id' => 1, 'customer_billing_receipt_id' => $receiptId, 'sales_project_id' => $projectId,
            'created_at' => now(), 'updated_at' => now()];
    }

    private function deliveryRow(int $id, int $projectId, ?int $parentId, ?int $customerId, string $date, float $quantity, float $price): array
    {
        return ['id' => $id, 'tenant_id' => 1, 'sales_project_id' => $projectId, 'associate_id' => 9,
            'parent_delivery_id' => $parentId, 'customer_id' => $customerId, 'product_id' => 99,
            'delivery_date' => $date, 'quantity' => $quantity, 'unit_price' => $price,
            'gross_value' => $quantity * $price, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()];
    }

    public function test_customer_and_consolidated_pdf_items_are_alphabetical_without_mutating_receipt_data(): void
    {
        $project = $this->project(10, 'PNAE Agosto');
        $customer = new Customer;
        $customer->setRawAttributes(['id' => 50, 'tenant_id' => 1, 'name' => 'Escola Central'], true);
        $distributions = collect();
        foreach (['Tomate', 'rúcula', 'Banana', 'Ábobora'] as $index => $name) {
            $product = new Product;
            $product->setRawAttributes(['id' => 90 + $index, 'tenant_id' => 1, 'name' => $name, 'unit' => 'kg'], true);
            $row = $this->distribution(100 + $index, 10, '2026-08-18');
            $row->product_id = $product->id;
            $row->customer_id = 50;
            $row->setRelation('product', $product);
            $row->setRelation('customer', $customer);
            $distributions->push($row);
        }
        $receipt = new CustomerBillingReceipt(['tenant_id' => 1, 'sales_project_id' => 10, 'customer_id' => 50,
            'status' => 'draft', 'delivery_ids' => [100, 101, 102, 103]]);
        $before = $receipt->getAttributes();
        $customerData = CustomerBillingReceiptResource::buildCustomerReceiptData($distributions, $receipt, null, $project, $customer, collect([$project]));
        $organizationData = CustomerBillingReceiptResource::buildOrganizationReportData($distributions, $receipt, null, $project, new Organization(['name' => 'Prefeitura']), collect([$project]));
        $expected = ['Ábobora', 'Banana', 'rúcula', 'Tomate'];
        self::assertSame($expected, array_column($customerData['productRows'], 'product'));
        self::assertSame($expected, array_column($customerData['projectGroups'][0]['rows'], 'product'));
        self::assertSame($expected, array_column($organizationData['priceGroups'][0]['table'], 'product'));
        self::assertSame(400.0, $customerData['totalGross']);
        self::assertSame(400.0, $organizationData['totalGross']);
        self::assertSame($before, $receipt->getAttributes());
        self::assertSame(['Tomate', 'rúcula', 'Banana', 'Ábobora'], $distributions->pluck('product.name')->all());
    }

    private function project(int $id, string $title): SalesProject
    {
        $project = new SalesProject;
        $project->setRawAttributes([
            'id' => $id,
            'tenant_id' => 1,
            'title' => $title,
            'type' => 'pnae',
            'admin_fee_percentage' => 0,
        ], true);
        $project->exists = true;

        return $project;
    }

    private function distribution(int $id, int $projectId, string $date): ProductionDelivery
    {
        $distribution = new ProductionDelivery;
        $distribution->setRawAttributes([
            'id' => $id,
            'tenant_id' => 1,
            'sales_project_id' => $projectId,
            'quantity' => 10,
            'unit_price' => 10,
            'gross_value' => 100,
            'delivery_date' => $date,
            'status' => 'approved',
        ], true);
        $distribution->setAttribute('delivery_date', Carbon::parse($date));

        return $distribution;
    }

    private function pricedDistribution(int $id, string $quantity, string $price, int $productId): ProductionDelivery
    {
        $distribution = new ProductionDelivery;
        $distribution->setRawAttributes([
            'id' => $id,
            'tenant_id' => 1,
            'sales_project_id' => 10,
            'product_id' => $productId,
            'quantity' => $quantity,
            'unit_price' => $price,
            'gross_value' => bcmul($quantity, $price, 8),
            'delivery_date' => '2026-01-15',
            'status' => 'approved',
        ], true);
        $distribution->exists = true;

        return $distribution;
    }

    private function fee(int $id, int $projectId, string $name, float $value): array
    {
        return [
            'id' => $id,
            'tenant_id' => 1,
            'sales_project_id' => $projectId,
            'name' => $name,
            'type' => 'percentage',
            'nature' => 'discount',
            'value' => $value,
            'active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
