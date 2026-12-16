<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_researches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('price_table_id')->nullable()->unique()->constrained();
            $table->text('methodology')->nullable();
            $table->json('approved_prices')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });
        Schema::create('price_research_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_research_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->string('unit', 10);
            $table->string('source', 160);
            $table->date('quoted_on');
            $table->decimal('price', 10, 4);
            $table->timestamps();
            $table->unique(['price_research_id', 'product_id', 'source', 'quoted_on'], 'research_quote_source_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_research_quotes');
        Schema::dropIfExists('price_researches');
    }
};
