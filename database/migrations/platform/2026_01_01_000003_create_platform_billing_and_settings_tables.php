<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_subscription_id')->nullable()->constrained('tenant_subscriptions')->nullOnDelete();
            $table->string('invoice_number', 64)->unique();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency', 8)->default('IDR');
            $table->string('status', 24)->default('pending'); // draft, pending, paid, cancelled, expired
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_proof_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'inv_tenant_status_idx');
        });

        Schema::connection('platform')->create('platform_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('payment_number', 64)->unique();
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 40)->default('manual_transfer');
            $table->string('reference_number', 120)->nullable();
            $table->string('status', 24)->default('pending'); // pending, verified, rejected
            $table->foreignId('verified_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'ppay_tenant_status_idx');
        });

        Schema::connection('platform')->create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 120)->unique();
            $table->text('setting_value')->nullable();
            $table->string('value_type', 24)->default('string'); // string, boolean, integer, json
            $table->foreignId('updated_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection('platform')->create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('module', 64);
            $table->string('action', 100);
            $table->string('severity', 20)->default('info'); // info, important, critical
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at'], 'pal_tenant_created_idx');
            $table->index(['platform_user_id', 'created_at'], 'pal_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('platform_audit_logs');
        Schema::connection('platform')->dropIfExists('platform_settings');
        Schema::connection('platform')->dropIfExists('platform_payments');
        Schema::connection('platform')->dropIfExists('invoices');
    }
};
