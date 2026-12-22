<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_staged_operations', function (Blueprint $table): void {
            $table->string('undo_status', 24)->nullable()->index()->after('status');
            $table->timestamp('undone_at')->nullable()->after('committed_at');
            $table->foreignId('undone_by')->nullable()->after('undone_at')->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 255)->nullable()->after('undone_by');
            $table->json('undo_result')->nullable()->after('undo_reason');
            $table->string('reverses_operation_id', 36)->nullable()->index()->after('undo_result');
        });

        Schema::table('mcp_tenant_settings', function (Blueprint $table): void {
            $table->json('allowed_server_hosts')->nullable()->after('allowed_agents');
            $table->json('allowed_origins')->nullable()->after('allowed_server_hosts');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_tenant_settings', function (Blueprint $table): void {
            $table->dropColumn(['allowed_server_hosts', 'allowed_origins']);
        });

        Schema::table('mcp_staged_operations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('undone_by');
            $table->dropColumn([
                'undo_status',
                'undone_at',
                'undo_reason',
                'undo_result',
                'reverses_operation_id',
            ]);
        });
    }
};
