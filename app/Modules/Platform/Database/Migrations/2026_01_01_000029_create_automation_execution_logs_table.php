<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_execution_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('automation_rule_id')->constrained('automation_rules')->cascadeOnDelete();
            $table->string('trigger_event', 100);
            $table->string('source_type', 100);
            $table->unsignedBigInteger('source_id');
            $table->enum('status', ['success', 'failed', 'skipped']);
            $table->unsignedInteger('execution_time_ms')->default(0);
            $table->json('log_details')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['automation_rule_id', 'created_at'], 'idx_auto_exec_rule');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'idx_auto_exec_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_execution_logs');
    }
};