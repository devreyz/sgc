<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('contribution_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        Schema::create('contribution_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedSmallInteger('interval_months')->default(1);
            $table->unsignedSmallInteger('installments')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('contribution_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('associate_id')->constrained()->restrictOnDelete();
            $table->date('first_due_on');
            $table->date('end_on')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->string('stop_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['contribution_plan_id', 'associate_id'], 'contribution_member_plan_unique');
            $table->index(['tenant_id', 'associate_id']);
        });
        Schema::create('contribution_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_enrollment_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('description', 160);
            $table->date('due_on');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('waived_at')->nullable();
            $table->string('waiver_reason', 500)->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['contribution_enrollment_id', 'sequence'], 'contribution_charge_sequence_unique');
            $table->index(['tenant_id', 'due_on']);
        });
        Schema::create('contribution_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_charge_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_receipt_id')->unique()->constrained()->restrictOnDelete();
            $table->uuid('operation_key');
            $table->timestamps();
            $table->unique(['tenant_id', 'operation_key']);
        });
    }

    public function down(): void
    {
        foreach (['contribution_payments', 'contribution_charges', 'contribution_enrollments', 'contribution_plans', 'contribution_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
