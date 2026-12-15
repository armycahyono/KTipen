<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('impersonator_id')->nullable();
            $table->enum('source', ['web', 'pos', 'api', 'mobile', 'system', 'automation'])->default('web');
            $table->enum('event', ['created', 'updated', 'deleted', 'restored', 'force_deleted']);
            $table->string('auditable_type', 100);
            $table->unsignedBigInteger('auditable_id');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'auditable_type', 'auditable_id'], 'idx_audit_tenant_auditable');
            $table->index(['tenant_id', 'user_id'], 'idx_audit_tenant_user');
            $table->index(['tenant_id', 'created_at'], 'idx_audit_tenant_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};