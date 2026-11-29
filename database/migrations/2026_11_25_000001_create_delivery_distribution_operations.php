<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_distribution_operations', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('reception_id');
            $table->unsignedBigInteger('user_id');
            $table->uuid('operation_key');
            $table->char('payload_hash', 64);
            $table->json('result');
            $table->timestamp('created_at');
            $table->primary(['tenant_id', 'reception_id', 'user_id', 'operation_key'], 'delivery_dist_operations_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_distribution_operations');
    }
};
