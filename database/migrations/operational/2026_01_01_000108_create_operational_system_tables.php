<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('setting_key', 120);
            $table->text('setting_value')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'setting_key'], 'tset_tenant_key_uq');
        });

        Schema::connection('operational')->create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('document_type', 48);
            $table->string('prefix', 24);
            $table->string('period_key', 16)->default('');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'document_type', 'period_key'], 'dseq_tenant_type_period_uq');
        });

        Schema::connection('operational')->create('operational_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 64);
            $table->string('action', 100);
            $table->string('severity', 20)->default('info');
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at'], 'oal_tenant_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('operational_audit_logs');
        Schema::connection('operational')->dropIfExists('document_sequences');
        Schema::connection('operational')->dropIfExists('tenant_settings');
    }
};
