<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Http\Controllers\Associate\AssociatePortalDataController;
use App\Models\AssociateReceipt;
use App\Models\User;
use App\Services\AssociateFinancialSummaryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AssociatePortalFinancialTruthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['associate_receipt_payments', 'production_deliveries', 'associate_receipts', 'project_fees', 'sales_projects'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('sales_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->decimal('admin_fee_percentage', 10, 4)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('project_fees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->string('name');
            $table->string('receipt_column_name')->nullable();
            $table->string('type', 20)->default('percentage');
            $table->string('nature', 20)->default('discount');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('value', 10, 4);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('sales_projects')->insert([
            'id' => 20,
            'tenant_id' => 1,
            'admin_fee_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('associate_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedSmallInteger('receipt_year')->default(2026);
            $table->unsignedInteger('receipt_number')->default(1);
            $table->date('issued_at')->nullable();
            $table->string('status')->default('draft');
            $table->decimal('total_gross', 14, 4)->default(0);
            $table->decimal('total_fees', 14, 4)->default(0);
            $table->decimal('total_net', 14, 4)->default(0);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->json('fee_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('production_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedBigInteger('parent_delivery_id')->nullable();
            $table->decimal('quantity', 12, 4)->default(0);
            $table->decimal('unit_price', 12, 4)->default(0);
            $table->decimal('gross_value', 14, 4)->default(0);
            $table->decimal('admin_fee_amount', 14, 4)->nullable();
            $table->decimal('net_value', 14, 4)->nullable();
            $table->string('status')->default('pending');
            $table->string('billing_status')->nullable();
            $table->boolean('paid')->default(false);
            $table->unsignedBigInteger('associate_receipt_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('associate_receipt_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('associate_receipt_id');
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->timestamps();
        });
    }

    public function test_member_portal_financial_summary_uses_only_approved_distributions(): void
    {
        $this->insertDelivery(1, null, 0, 0, 'approved');
        $this->insertDelivery(2, 1, 120, 108, 'approved', 12);
        $this->insertDelivery(3, 1, 90, 81, 'rejected', 9);
        $this->insertDelivery(4, 1, 999, 899.10, 'approved', 99.90, tenantId: 2);

        $summary = app(AssociateFinancialSummaryService::class)->summary(1, 30, 20);

        $this->assertSame(1, $summary['distribution_count']);
        $this->assertSame(120.0, $summary['total_gross']);
        $this->assertSame(12.0, $summary['total_fees']);
        $this->assertSame(108.0, $summary['total_net']);
        $this->assertSame(108.0, $summary['unbilled']);
        $this->assertSame(108.0, $summary['outstanding']);
    }

    public function test_receipt_display_is_recalculated_from_distributions_and_payments(): void
    {
        DB::table('associate_receipts')->insert([
            'id' => 10,
            'tenant_id' => 1,
            'sales_project_id' => 20,
            'associate_id' => 30,
            'status' => ReceiptStatus::PARTIALLY_PAID->value,
            'total_gross' => 0,
            'total_fees' => 0,
            'total_net' => 0,
            'amount_paid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->insertDelivery(2, 1, 120, 108, 'approved', 12, receiptId: 10);
        DB::table('associate_receipt_payments')->insert([
            'tenant_id' => 1,
            'associate_receipt_id' => 10,
            'amount' => 40,
            'payment_date' => '2026-08-15',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $totals = app(AssociateFinancialSummaryService::class)
            ->receiptTotals(AssociateReceipt::query()->findOrFail(10));

        $this->assertSame(120.0, $totals['gross']);
        $this->assertSame(12.0, $totals['fees']);
        $this->assertSame(108.0, $totals['net']);
        $this->assertSame(40.0, $totals['paid']);
        $this->assertSame(68.0, $totals['remaining']);
        $this->assertSame(1, $totals['distribution_count']);

        $summary = app(AssociateFinancialSummaryService::class)->summary(1, 30, 20);
        $this->assertSame(108.0, $summary['receipt_issued']);
        $this->assertSame(40.0, $summary['receipt_paid']);
        $this->assertSame(68.0, $summary['receivable']);
        $this->assertSame(68.0, $summary['outstanding']);
        $this->assertSame(40.0, $summary['paid']);
        $this->assertSame(0.0, $summary['unbilled']);
    }

    public function test_approved_receipt_balance_comes_from_the_snapshot_even_without_current_links(): void
    {
        DB::table('associate_receipts')->insert([
            'id' => 10, 'tenant_id' => 1, 'sales_project_id' => 20, 'associate_id' => 30,
            'status' => ReceiptStatus::PARTIALLY_PAID->value, 'total_gross' => '120.0000',
            'total_fees' => '19.9950', 'total_net' => '100.0050', 'amount_paid' => '40.00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $service = app(AssociateFinancialSummaryService::class);
        $receipt = AssociateReceipt::query()->findOrFail(10);
        $totals = $service->receiptTotals($receipt);
        $summary = $service->summary(1, 30, 20);

        $this->assertSame(100.01, $totals['net']);
        $this->assertSame(60.01, $totals['remaining']);
        $this->assertSame(0, $totals['distribution_count']);
        $this->assertSame(100.01, $summary['receipt_issued']);
        $this->assertSame(60.01, $summary['receivable']);
        $this->assertSame('100.0050', $receipt->fresh()->total_net);
    }

    public function test_portal_uses_all_project_fees_through_the_receipt_calculator(): void
    {
        DB::table('sales_projects')->where('id', 20)->update(['admin_fee_percentage' => 1.85]);
        DB::table('project_fees')->insert([
            [
                'tenant_id' => 1, 'sales_project_id' => 20, 'name' => 'Taxa 1',
                'type' => 'percentage', 'nature' => 'discount', 'sort_order' => 1,
                'value' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'tenant_id' => 1, 'sales_project_id' => 20, 'name' => 'Taxa 2',
                'type' => 'percentage', 'nature' => 'discount', 'sort_order' => 2,
                'value' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        $this->insertDelivery(2, 1, 2314.50, 2301.68, 'approved', 12.82);

        $summary = app(AssociateFinancialSummaryService::class)->summary(1, 30, 20);

        $this->assertEqualsWithDelta(231.45, $summary['total_fees'], 0.00001);
        $this->assertEqualsWithDelta(2083.05, $summary['total_net'], 0.00001);
        $this->assertEqualsWithDelta(2083.05, $summary['unbilled'], 0.00001);
        $this->assertCount(2, $summary['fee_breakdown']);
        $this->assertEqualsWithDelta(
            $summary['total_fees'],
            array_sum(array_column($summary['fee_breakdown'], 'amount')),
            0.00001,
        );
    }

    public function test_home_and_statement_show_the_same_receivable_when_distributions_await_issuance(): void
    {
        Schema::table('sales_projects', function (Blueprint $table): void {
            $table->string('status')->default('completed');
            $table->boolean('restrict_participants')->default(false);
            $table->string('title')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('max_total_value_per_associate', 14, 2)->nullable();
        });
        Schema::table('production_deliveries', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable();
            $table->date('delivery_date')->nullable();
        });
        Schema::create('project_associates', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->string('status');
        });
        Schema::create('associates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->softDeletes();
        });
        DB::table('associates')->insert(['id' => 30, 'tenant_id' => 1, 'user_id' => 99]);
        $this->insertDelivery(2, 1, 100, 90, 'approved', 10);
        $this->insertDelivery(3, 1, 50, 45, 'approved', 5);
        DB::table('production_deliveries')->where('id', 2)->update(['billing_status' => 'billed']);

        session(['tenant_id' => 1]);
        $request = Request::create('/tenant-a/associate/data/ledger/summary');
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => (new User)->forceFill(['id' => 99]));
        $controller = app(AssociatePortalDataController::class);
        $home = $controller->dashboard($request)->getData(true)['summary'];
        $statement = $controller->ledger($request)->getData(true);

        $this->assertSame(90, $statement['receivable']);
        $this->assertSame(135, $statement['outstanding']);
        $this->assertSame($statement['receivable'], $home['receivable']);
        $this->assertSame(45, $home['unbilled']);
    }

    private function insertDelivery(
        int $id,
        ?int $parentId,
        float $gross,
        float $net,
        string $status,
        float $fee = 0,
        int $tenantId = 1,
        ?int $receiptId = null,
    ): void {
        DB::table('production_deliveries')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'sales_project_id' => 20,
            'associate_id' => 30,
            'parent_delivery_id' => $parentId,
            'quantity' => $parentId ? 10 : 20,
            'unit_price' => $parentId ? $gross / 10 : 0,
            'gross_value' => $gross,
            'admin_fee_amount' => $fee,
            'net_value' => $net,
            'status' => $status,
            'billing_status' => 'unbilled',
            'paid' => false,
            'associate_receipt_id' => $receiptId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
