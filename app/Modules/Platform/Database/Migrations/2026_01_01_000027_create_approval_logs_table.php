<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('approval_request_id');
            $table->foreignId('workflow_step_id')->nullable()->constrained('workflow_steps')->nullOnDelete();
            $table->foreignId('action_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('action', ['requested', 'approved', 'rejected', 'escalated', 'cancelled']);
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['approval_request_id', 'created_at'], 'idx_appr_log_request');
            $table->index('action_by_user_id', 'idx_appr_log_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_logs');
    }
};