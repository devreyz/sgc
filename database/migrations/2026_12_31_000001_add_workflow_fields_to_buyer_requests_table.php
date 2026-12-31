<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('buyer_requests')) {
            Schema::table('buyer_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('buyer_requests', 'workflow_status')) {
                    $table->string('workflow_status', 32)->default('pending')->after('status');
                }
                if (! Schema::hasColumn('buyer_requests', 'assigned_to')) {
                    $table->foreignId('assigned_to')->nullable()->after('workflow_status')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('buyer_requests', 'forwarded_by')) {
                    $table->foreignId('forwarded_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('buyer_requests', 'forwarded_at')) {
                    $table->timestamp('forwarded_at')->nullable()->after('forwarded_by');
                }
                if (! Schema::hasColumn('buyer_requests', 'handled_notes')) {
                    $table->text('handled_notes')->nullable()->after('forwarded_at');
                }

                $table->index(['tenant_id', 'workflow_status'], 'buyer_req_tenant_wf_idx');
                $table->index(['tenant_id', 'assigned_to'], 'buyer_req_tenant_assigned_idx');
            });
        }

        if (Schema::hasTable('production_deliveries')) {
            Schema::table('production_deliveries', function (Blueprint $table) {
                if (! Schema::hasColumn('production_deliveries', 'buyer_request_id')) {
                    $table->foreignId('buyer_request_id')->nullable()->after('project_demand_id')->constrained('buyer_requests')->nullOnDelete();
                    $table->index(['tenant_id', 'buyer_request_id'], 'prod_del_tenant_buyer_req_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('production_deliveries') && Schema::hasColumn('production_deliveries', 'buyer_request_id')) {
            Schema::table('production_deliveries', function (Blueprint $table) {
                $table->dropIndex('prod_del_tenant_buyer_req_idx');
                $table->dropConstrainedForeignId('buyer_request_id');
            });
        }

        if (Schema::hasTable('buyer_requests')) {
            Schema::table('buyer_requests', function (Blueprint $table) {
                $table->dropIndex('buyer_req_tenant_wf_idx');
                $table->dropIndex('buyer_req_tenant_assigned_idx');

                if (Schema::hasColumn('buyer_requests', 'forwarded_by')) {
                    $table->dropConstrainedForeignId('forwarded_by');
                }
                if (Schema::hasColumn('buyer_requests', 'assigned_to')) {
                    $table->dropConstrainedForeignId('assigned_to');
                }
                foreach (['workflow_status', 'forwarded_at', 'handled_notes'] as $column) {
                    if (Schema::hasColumn('buyer_requests', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
