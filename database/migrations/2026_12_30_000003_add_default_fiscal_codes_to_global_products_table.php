<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('global_products')) {
            return;
        }

        Schema::table('global_products', function (Blueprint $table): void {
            if (! Schema::hasColumn('global_products', 'default_ncm')) {
                $table->string('default_ncm', 8)->nullable()->comment('Sugestão padrão de NCM (8 dígitos)');
            }
            if (! Schema::hasColumn('global_products', 'default_cest')) {
                $table->string('default_cest', 7)->nullable()->comment('Sugestão padrão de CEST (7 dígitos)');
            }
            if (! Schema::hasColumn('global_products', 'default_cfop')) {
                $table->string('default_cfop', 4)->nullable()->comment('Sugestão padrão de CFOP (4 dígitos)');
            }
            if (! Schema::hasColumn('global_products', 'default_fiscal_origin')) {
                $table->unsignedTinyInteger('default_fiscal_origin')->nullable()->comment('Sugestão padrão de origem (Tabela A NF-e)');
            }
            if (! Schema::hasColumn('global_products', 'default_unit')) {
                $table->string('default_unit', 10)->nullable()->comment('Sugestão padrão de unidade comercial');
            }
        });

        // Preenche automaticamente apenas registros ainda sem NCM padrão (nunca sobrescreve edições manuais)
        $seedPath = database_path('seeders/global-products-v1.json');
        if (is_file($seedPath) && DB::table('global_products')->exists()) {
            $rows = json_decode((string) file_get_contents($seedPath), true);
            if (is_array($rows)) {
                $now = now();
                foreach ($rows as $row) {
                    if (empty($row['code']) || empty($row['default_ncm'])) {
                        continue;
                    }
                    DB::table('global_products')
                        ->where('code', $row['code'])
                        ->whereNull('default_ncm')
                        ->update([
                            'default_ncm' => $row['default_ncm'],
                            'default_cest' => $row['default_cest'] ?? null,
                            'default_cfop' => $row['default_cfop'] ?? '5101',
                            'default_fiscal_origin' => $row['default_fiscal_origin'] ?? 0,
                            'default_unit' => $row['default_unit'] ?? null,
                            'updated_at' => $now,
                        ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('global_products')) {
            return;
        }

        Schema::table('global_products', function (Blueprint $table): void {
            foreach (['default_unit', 'default_fiscal_origin', 'default_cfop', 'default_cest', 'default_ncm'] as $column) {
                if (Schema::hasColumn('global_products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
