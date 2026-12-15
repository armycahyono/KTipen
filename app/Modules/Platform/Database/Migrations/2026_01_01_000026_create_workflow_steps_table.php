<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained('workflow_definitions')->cascadeOnDelete();
            $table->unsignedInteger('step_order');
            $table->string('step_name', 100);
            $table->json('condition_expression')->nullable();
            $table->enum('approver_type', ['role', 'user', 'branch_manager', 'direct_supervisor']);
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sla_hours')->default(24);
            $table->unsignedBigInteger('escalation_user_id')->nullable();
            $table->timestamps();

            $table->unique(['workflow_definition_id', 'step_order'], 'uq_wf_step_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_steps');
    }
};