<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('pos_terminal_id')->nullable()->constrained('pos_terminals')->nullOnDelete();
            $table->foreignId('cashier_shift_id')->nullable()->constrained('cashier_shifts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('sales_order_id')->nullable(); // FK ke sales_orders di Batch 12 (Pass 2)
            $table->string('invoice_number', 50);
            $table->char('offline_sale_uuid', 36)->nullable();
            $table->dateTime('sale_date');
            $table->string('order_type', 50)->default('pos'); // pos, dine_in, takeaway, delivery, online, b2b
            $table->decimal('subtotal', 20, 4)->default(0.0000);
            $table->decimal('discount_amount', 20, 4)->default(0.0000);
            $table->decimal('tax_amount', 20, 4)->default(0.0000);
            $table->decimal('additional_charges_amount', 20, 4)->default(0.0000);
            $table->decimal('rounding_amount', 20, 4)->default(0.0000);
            $table->decimal('grand_total', 20, 4)->default(0.0000);
            $table->decimal('paid_amount', 20, 4)->default(0.0000);
            $table->decimal('change_amount', 20, 4)->default(0.0000);
            $table->string('payment_status', 50)->default('unpaid'); // unpaid, partially_paid, paid, refunded
            $table->string('status', 50)->default('completed'); // draft, completed, voided, returned
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'invoice_number']);
            $table->index(['tenant_id', 'branch_id', 'sale_date', 'status'], 'idx_sales_search');
            $table->index(['offline_sale_uuid'], 'idx_sales_offline_uuid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};