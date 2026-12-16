<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_tables', function (Blueprint $table) {
            $table->foreignId('predecessor_id')->nullable()->constrained('price_tables');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
        });
        Schema::table('sales_projects', function (Blueprint $table) {
            $table->foreignId('price_table_id')->nullable()->constrained('price_tables');
            $table->foreignId('contract_price_table_id')->nullable()->constrained('price_tables');
        });
        Schema::table('tenants', fn (Blueprint $table) => $table->foreignId('default_price_table_id')->nullable()->constrained('price_tables'));
        Schema::table('price_table_items', fn (Blueprint $table) => $table->string('unit_snapshot', 10)->nullable());
        DB::table('price_table_items as i')->join('products as p', 'p.id', '=', 'i.product_id')
            ->join('price_tables as t', 't.id', '=', 'i.price_table_id')->whereColumn('p.tenant_id', 't.tenant_id')
            ->select('i.id', 'p.unit')->chunkById(500, function ($items) {
                foreach ($items as $item) DB::table('price_table_items')->where('id', $item->id)->update(['unit_snapshot' => $item->unit]);
            }, 'i.id', 'id');
        // Existing active lists stay active with their IDs and historical operations unchanged.
        DB::table('price_tables')->where('active', true)->whereNull('published_at')->update(['published_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('price_table_items', fn (Blueprint $table) => $table->dropColumn('unit_snapshot'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropConstrainedForeignId('default_price_table_id'));
        Schema::table('sales_projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_price_table_id');
            $table->dropConstrainedForeignId('price_table_id');
        });
        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('predecessor_id');
            $table->dropColumn(['published_at', 'superseded_at']);
        });
    }
};
