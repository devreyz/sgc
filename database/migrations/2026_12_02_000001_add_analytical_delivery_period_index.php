<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_deliveries', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'sales_project_id', 'status', 'deleted_at', 'delivery_date'],
                'pd_analytical_period_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('production_deliveries', function (Blueprint $table): void {
            $table->dropIndex('pd_analytical_period_idx');
        });
    }
};
