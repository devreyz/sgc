<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_project_organizations') && ! Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config')) {
            Schema::table('sales_project_organizations', function (Blueprint $table): void {
                $table->boolean('allow_buyer_limit_config')->default(false);
            });
        }

        if (! Schema::hasTable('buyer_project_limit_requests')) {
            Schema::create('buyer_project_limit_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('sales_project_id')->constrained('sales_projects')->cascadeOnDelete();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('pending'); // pending, approved, rejected
                $table->boolean('proposed_enforce_request_limits')->nullable();
                $table->decimal('proposed_financial_limit', 14, 2)->nullable();
                $table->json('proposed_items')->nullable();
                $table->json('current_snapshot')->nullable();
                $table->text('justification')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status'], 'bplr_tenant_status_idx');
                $table->index(['sales_project_id', 'organization_id'], 'bplr_project_org_idx');
            });
        } else {
            $indexes = collect(Schema::getIndexes('buyer_project_limit_requests'));
            $hasCols = static fn (array $columns): bool => $indexes->contains(
                static fn (array $index): bool => ($index['columns'] ?? []) === $columns
            );

            Schema::table('buyer_project_limit_requests', function (Blueprint $table) use ($hasCols): void {
                if (! $hasCols(['tenant_id', 'status'])) {
                    $table->index(['tenant_id', 'status'], 'bplr_tenant_status_idx');
                }
                if (! $hasCols(['sales_project_id', 'organization_id'])) {
                    $table->index(['sales_project_id', 'organization_id'], 'bplr_project_org_idx');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_project_limit_requests');

        if (Schema::hasTable('sales_project_organizations') && Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config')) {
            Schema::table('sales_project_organizations', function (Blueprint $table): void {
                $table->dropColumn('allow_buyer_limit_config');
            });
        }
    }
};
