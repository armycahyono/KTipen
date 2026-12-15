<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shift_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cashier_shift_id')->constrained('cashier_shifts')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->decimal('expected_amount', 20, 4)->default(0.0000);
            $table->decimal('actual_amount', 20, 4)->nullable();
            $table->decimal('difference', 20, 4)->default(0.0000);
            $table->integer('transaction_count')->default(0);
            $table->timestamps();

            $table->unique(['cashier_shift_id', 'payment_method_id'], 'uq_csp_shift_pm');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shift_payments');
    }
};