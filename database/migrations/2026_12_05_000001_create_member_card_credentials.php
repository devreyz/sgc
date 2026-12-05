<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('associates', fn (Blueprint $table) => $table->string('card_photo_path')->nullable());
        Schema::create('member_card_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('associate_id')->constrained()->restrictOnDelete();
            $table->string('identifier', 64)->unique();
            $table->string('code_hash');
            $table->unsignedInteger('failures')->default(0);
            $table->timestamp('blocked_until')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'associate_id', 'revoked_at']);
        });
        Schema::create('member_card_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_card_credential_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_card_sessions');
        Schema::dropIfExists('member_card_credentials');
        Schema::table('associates', fn (Blueprint $table) => $table->dropColumn('card_photo_path'));
    }
};
