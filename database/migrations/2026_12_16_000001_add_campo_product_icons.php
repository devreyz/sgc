<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['global_products', 'products'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('icon_key', 100)->nullable());
        }
    }

    public function down(): void
    {
        foreach (['products', 'global_products'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('icon_key'));
        }
    }
};
