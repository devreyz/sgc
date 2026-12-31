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
                if (! Schema::hasColumn('buyer_requests', 'open_for_members')) {
                    $table->boolean('open_for_members')->default(false)->after('workflow_status');
                }
                if (! Schema::hasColumn('buyer_requests', 'opened_for_members_at')) {
                    $table->timestamp('opened_for_members_at')->nullable()->after('open_for_members');
                }
                if (! Schema::hasColumn('buyer_requests', 'cancelled_by')) {
                    $table->foreignId('cancelled_by')->nullable()->after('handled_notes')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('buyer_requests', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
                }
                if (! Schema::hasColumn('buyer_requests', 'cancellation_reason')) {
                    $table->text('cancellation_reason')->nullable()->after('cancelled_at');
                }
            });
        }

        if (! Schema::hasTable('buyer_request_allocations')) {
            Schema::create('buyer_request_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('buyer_request_id')->constrained('buyer_requests')->cascadeOnDelete();
                $table->foreignId('buyer_request_item_id')->constrained('buyer_request_items')->cascadeOnDelete();
                $table->foreignId('associate_id')->constrained('associates')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('origin', 20)->default('registrar');
                $table->decimal('quantity', 14, 4);
                $table->string('status', 24)->default('pending');
                $table->text('notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('production_delivery_id')->nullable()->constrained('production_deliveries')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['buyer_request_id', 'buyer_request_item_id'], 'br_alloc_req_item_idx');
                $table->index(['tenant_id', 'associate_id'], 'br_alloc_tenant_assoc_idx');
            });
        }

        if (! Schema::hasTable('buyer_request_negotiations')) {
            Schema::create('buyer_request_negotiations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('buyer_request_item_id')->constrained('buyer_request_items')->cascadeOnDelete();
                $table->foreignId('from_associate_id')->constrained('associates')->cascadeOnDelete();
                $table->foreignId('to_associate_id')->constrained('associates')->cascadeOnDelete();
                $table->decimal('proposed_from_quantity', 14, 4);
                $table->decimal('proposed_to_quantity', 14, 4);
                $table->string('message', 500)->nullable();
                $table->string('status', 20)->default('pending');
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                $table->index(['buyer_request_item_id', 'status'], 'br_neg_item_status_idx');
                $table->index(['to_associate_id', 'status'], 'br_neg_to_assoc_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_request_negotiations');
        Schema::dropIfExists('buyer_request_allocations');

        if (Schema::hasTable('buyer_requests')) {
            Schema::table('buyer_requests', function (Blueprint $table) {
                if (Schema::hasColumn('buyer_requests', 'cancelled_by')) {
                    $table->dropConstrainedForeignId('cancelled_by');
                }
                foreach (['open_for_members', 'opened_for_members_at', 'cancelled_at', 'cancellation_reason'] as $col) {
                    if (Schema::hasColumn('buyer_requests', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
