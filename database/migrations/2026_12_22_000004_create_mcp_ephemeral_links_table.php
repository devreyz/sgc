<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_ephemeral_links')) {
            return;
        }

        Schema::create('mcp_ephemeral_links', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mcp_grant_id')->constrained('mcp_grants')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('purpose', 64);
            $table->string('title', 191);
            $table->string('filename', 191)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->string('storage_path', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedSmallInteger('max_uses')->default(5);
            $table->unsignedSmallInteger('uses_count')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'kind', 'expires_at'], 'mcp_ephemeral_tenant_kind_exp_idx');
            $table->index(['mcp_grant_id', 'revoked_at'], 'mcp_ephemeral_grant_rev_idx');
            $table->index(['expires_at'], 'mcp_ephemeral_exp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_ephemeral_links');
    }
};
