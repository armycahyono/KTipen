<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('saas_invoices')) {
            return;
        }

        Schema::create('saas_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 50)->unique();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('subscription_plan_id');
            $table->unsignedInteger('duration_months')->default(1);
            $table->decimal('amount', 15, 2)->default(0);
            $table->unsignedInteger('unique_code')->default(0);
            $table->decimal('total_payable', 15, 2)->default(0);
            $table->string('payment_mode', 30)->default('manual_transfer');
            $table->string('payment_channel', 80)->nullable();
            $table->string('status', 30)->default('unpaid')->index();
            $table->timestamp('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('proof_path', 255)->nullable();
            $table->string('sender_name', 120)->nullable();
            $table->string('sender_bank', 80)->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('verified_by_user_id')->nullable();
            $table->string('gateway_reference', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_invoices');
    }
};
