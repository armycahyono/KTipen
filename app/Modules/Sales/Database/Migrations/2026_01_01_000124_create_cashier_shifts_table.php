<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('pos_terminal_id')->nullable()->constrained('pos_terminals')->nullOnDelete();
            $table->string('shift_number', 50);
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->decimal('opening_cash', 20, 4)->default(0.0000);
            $table->decimal('expected_cash', 20, 4)->default(0.0000);
            $table->decimal('actual_cash', 20, 4)->nullable();
            $table->decimal('cash_difference', 20, 4)->default(0.0000);
            $table->decimal('total_sales_amount', 20, 4)->default(0.0000);
            $table->decimal('total_refunds_amount', 20, 4)->default(0.0000);
            $table->string('status', 50)->default('open'); // open, closed, audited
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'shift_number']);
            $table->index(['tenant_id', 'branch_id', 'user_id', 'status'], 'idx_cs_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shifts');
    }
};