<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->string('invoice_number', 50);
            $table->string('supplier_invoice_number', 100);
            $table->date('invoice_date');
            $table->date('due_date');
            $table->decimal('subtotal', 20, 4)->default(0.0000);
            $table->decimal('discount_amount', 20, 4)->default(0.0000);
            $table->decimal('tax_amount', 20, 4)->default(0.0000);
            $table->decimal('total_amount', 20, 4)->default(0.0000);
            $table->decimal('paid_amount', 20, 4)->default(0.0000);
            $table->decimal('outstanding_amount', 20, 4)->default(0.0000);
            $table->string('status', 50)->default('unpaid'); // draft, unpaid, partially_paid, paid, cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'invoice_number']);
            $table->index(['tenant_id', 'supplier_id', 'status', 'due_date'], 'idx_si_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoices');
    }
};