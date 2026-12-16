<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('code')->nullable()->unique();
            $table->string('category')->nullable();
            $table->string('family')->nullable();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('global_product_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('global_product_id')->constrained()->cascadeOnDelete();
            $table->string('name')->index();
            $table->unique(['global_product_id', 'name']);
        });
        Schema::create('global_product_classifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('global_product_id')->constrained();
            $table->string('scheme', 40);
            $table->string('code', 40);
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->string('source_reference');
            $table->string('status', 24)->default('draft');
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['global_product_id', 'scheme', 'valid_from'], 'global_product_classification_vigency');
        });
        Schema::create('product_units', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('label');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('global_product_id')->nullable()->constrained();
            $table->index(['tenant_id', 'global_product_id']);
        });

        DB::table('products')->select(['id', 'unit'])->chunkById(500, function ($products) {
            $units = $products->pluck('unit')->filter(fn ($unit) => filled($unit))->unique()->map(
                fn ($unit) => ['code' => $unit, 'label' => $unit]
            )->values()->all();
            if ($units) {
                DB::table('product_units')->insertOrIgnore($units);
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'global_product_id']);
            $table->dropConstrainedForeignId('global_product_id');
        });
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('global_product_classifications');
        Schema::dropIfExists('global_product_aliases');
        Schema::dropIfExists('global_products');
    }
};
