<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('buyer_unit_authorizations')) {
            Schema::create('buyer_unit_authorizations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('sales_project_id')->nullable()->constrained('sales_projects')->nullOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('authorized_name', 160);
                $table->string('authorized_email', 190)->nullable();
                $table->string('token', 64)->unique('bua_token_uniq');
                $table->boolean('can_record_deliveries')->default(true);
                $table->boolean('can_request_conference')->default(true);
                $table->boolean('active')->default(true);
                $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'organization_id', 'active'], 'bua_tenant_org_active_idx');
                $table->index(['customer_id', 'active'], 'bua_customer_active_idx');
            });
        }

        if (! Schema::hasTable('buyer_delivery_conferences')) {
            Schema::create('buyer_delivery_conferences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('sales_project_id')->nullable()->constrained('sales_projects')->nullOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('customer_billing_receipt_id')->nullable()->constrained('customer_billing_receipts')->nullOnDelete();
                $table->foreignId('unit_authorization_id')->nullable()->constrained('buyer_unit_authorizations')->nullOnDelete();
                $table->string('kind', 30)->default('delivery_report'); // delivery_report, conference_request, correction_request
                $table->string('status', 20)->default('pending'); // pending, in_review, resolved, rejected
                $table->date('delivery_date')->nullable();
                $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('submitted_by_name', 160);
                $table->json('items');
                $table->text('notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status'], 'bdc_tenant_status_idx');
                $table->index(['customer_billing_receipt_id', 'status'], 'bdc_receipt_status_idx');
                $table->index(['sales_project_id', 'customer_id'], 'bdc_proj_cust_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_delivery_conferences');
        Schema::dropIfExists('buyer_unit_authorizations');
    }
};
