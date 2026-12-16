<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pdv_sale_items')) {
            Schema::table('pdv_sale_items', fn (Blueprint $table) => $table->decimal('unit_price', 14, 4)->change());
        }
        if (! Schema::hasTable('global_product_requests')) {
            Schema::create('global_product_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained();
                $table->foreignId('requested_by')->constrained('users');
                $table->string('name');
                $table->string('category')->nullable();
                $table->string('status', 20)->default('pending');
                $table->foreignId('global_product_id')->nullable()->constrained();
                $table->foreignId('reviewed_by')->nullable()->constrained('users');
                $table->string('reason', 500)->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('global_product_requests');
        // Preserve unit prices already recorded with four decimal places.
    }
};
