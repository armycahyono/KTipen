<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('payment_number', 50);
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->dateTime('payment_date');
            $table->decimal('tender_amount', 20, 4);
            $table->decimal('change_amount', 20, 4)->default(0.0000);
            $table->decimal('net_amount', 20, 4);
            $table->string('payment_type', 50)->default('sale'); // sale, receivable_collection, customer_deposit
            $table->string('reference_number', 100)->nullable();
            $table->string('status', 50)->default('completed'); // pending, completed, failed, refunded
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'payment_number']);
            $table->index(['tenant_id', 'payment_date', 'status'], 'idx_pay_search');
            $table->index(['idempotency_key'], 'idx_pay_idem');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};