<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_product_classifications', function (Blueprint $table) {
            $table->string('cfop', 4)->nullable();
            $table->string('crt', 1)->nullable();
            $table->string('origin_uf', 2)->nullable();
            $table->string('destination_uf', 2)->nullable();
            $table->string('ibs_cbs_cst', 3)->nullable();
            $table->string('reference_ncm', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('global_product_classifications', function (Blueprint $table) {
            $table->dropColumn(['cfop', 'crt', 'origin_uf', 'destination_uf', 'ibs_cbs_cst', 'reference_ncm']);
        });
    }
};
