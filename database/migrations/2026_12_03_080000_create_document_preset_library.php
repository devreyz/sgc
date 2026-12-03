<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_presets', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80);
            $table->unsignedInteger('version');
            $table->string('name', 150);
            $table->string('category', 80);
            $table->string('type_key', 100);
            $table->string('description', 500)->nullable();
            $table->json('configuration');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
            $table->unique(['code', 'version']);
            $table->index(['type_key', 'published_at']);
        });

        Schema::create('document_preset_activations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('document_preset_id')->constrained()->restrictOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type_key', 100);
            $table->string('scope', 45)->default('organization');
            $table->timestamps();
            $table->unique(['tenant_id', 'type_key', 'scope'], 'document_preset_scope_unique');
        });

        Schema::table('generated_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('template_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('generated_documents')->whereNull('template_id')->exists()) {
            throw new RuntimeException('Preserve os documentos nativos antes de reverter esta migração.');
        }
        Schema::table('generated_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('template_id')->nullable(false)->change();
        });
        Schema::dropIfExists('document_preset_activations');
        Schema::dropIfExists('document_presets');
    }
};
