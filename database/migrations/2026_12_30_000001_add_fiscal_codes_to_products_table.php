<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'cest')) {
                $table->string('cest', 7)->nullable()->after('ncm')->comment('Código CEST (7 dígitos)');
            }
            if (! Schema::hasColumn('products', 'cfop')) {
                $table->string('cfop', 4)->nullable()->after('cest')->comment('CFOP padrão de venda');
            }
            if (! Schema::hasColumn('products', 'gtin')) {
                $table->string('gtin', 14)->nullable()->after('cfop')->comment('GTIN/EAN ou SEM GTIN');
            }
            if (! Schema::hasColumn('products', 'fiscal_origin')) {
                $table->unsignedTinyInteger('fiscal_origin')->default(0)->after('gtin')->comment('Origem da mercadoria (Tabela A NF-e)');
            }
            if (! Schema::hasColumn('products', 'unit_taxable')) {
                $table->string('unit_taxable', 10)->nullable()->after('fiscal_origin')->comment('Unidade tributável (uTrib)');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            foreach (['unit_taxable', 'fiscal_origin', 'gtin', 'cfop', 'cest'] as $column) {
                if (Schema::hasColumn('products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
