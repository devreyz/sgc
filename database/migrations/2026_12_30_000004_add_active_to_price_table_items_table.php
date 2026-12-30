<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('price_table_items')) {
            return;
        }

        if (! Schema::hasColumn('price_table_items', 'active')) {
            Schema::table('price_table_items', function (Blueprint $table): void {
                $table->boolean('active')->default(true)->after('sale_price');
            });
        }

        $indexes = collect(Schema::getIndexes('price_table_items'));
        $hasIdx = $indexes->contains(
            static fn (array $index): bool => ($index['columns'] ?? []) === ['price_table_id', 'active']
        );
        if (! $hasIdx) {
            Schema::table('price_table_items', function (Blueprint $table): void {
                $table->index(['price_table_id', 'active'], 'pti_table_active_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('price_table_items')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('price_table_items'));
        $hasIdx = $indexes->contains(
            static fn (array $index): bool => ($index['name'] ?? null) === 'pti_table_active_idx'
        );
        if ($hasIdx) {
            Schema::table('price_table_items', function (Blueprint $table): void {
                $table->dropIndex('pti_table_active_idx');
            });
        }

        if (Schema::hasColumn('price_table_items', 'active')) {
            Schema::table('price_table_items', function (Blueprint $table): void {
                $table->dropColumn('active');
            });
        }
    }
};
