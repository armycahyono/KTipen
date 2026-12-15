<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_error_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('component', 50);
            $table->enum('error_level', ['warning', 'error', 'critical', 'fatal'])->default('error');
            $table->text('message');
            $table->string('exception_class', 255)->nullable();
            $table->mediumText('stack_trace')->nullable();
            $table->json('context_data')->nullable();
            $table->boolean('is_resolved')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by_user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'error_level', 'is_resolved'], 'idx_sys_err_tenant_level');
            $table->index('created_at', 'idx_sys_err_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_error_logs');
    }
};