<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_projects', function (Blueprint $table): void {
            $table->json('associate_receipt_presentation')->nullable();
        });
        Schema::table('document_templates', function (Blueprint $table): void {
            $table->boolean('show_verification_qr')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('sales_projects', fn (Blueprint $table) => $table->dropColumn('associate_receipt_presentation'));
        Schema::table('document_templates', fn (Blueprint $table) => $table->dropColumn('show_verification_qr'));
    }
};
