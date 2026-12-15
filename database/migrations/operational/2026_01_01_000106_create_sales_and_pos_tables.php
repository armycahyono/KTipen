<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('code', 40);
            $table->string('name', 100);
            $table->string('type', 32)->default('cash'); // cash, bank_transfer, qris, other
            $table->boolean('is_cash')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'pm_tenant_code_uq');
        });

        Schema::connection('operational')->create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 100);
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'code'], 'cr_tenant_branch_code_uq');
        });

        Schema::connection('operational')->create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('cash_register_id')->nullable()->constrained('cash_registers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('shift_number', 64);
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_cash', 15, 4)->default(0);
            $table->decimal('expected_cash', 15, 4)->default(0);
            $table->decimal('actual_cash', 15, 4)->nullable();
            $table->decimal('cash_difference', 15, 4)->nullable();
            $table->decimal('total_sales_amount', 15, 4)->default(0);
            $table->string('status', 24)->default('open'); // open, closed
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'shift_number'], 'cs_tenant_num_uq');
            $table->index(['tenant_id', 'branch_id', 'status'], 'cs_tenant_branch_status_idx');
        });

        Schema::connection('operational')->create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('cashier_shift_id')->constrained('cashier_shifts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 24); // cash_in, cash_out
            $table->decimal('amount', 15, 4);
            $table->string('reason', 255);
            $table->timestamp('moved_at')->useCurrent();
            $table->timestamps();

            $table->index(['tenant_id', 'cashier_shift_id'], 'cm_tenant_shift_idx');
        });

        Schema::connection('operational')->create('sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('cashier_shift_id')->nullable()->constrained('cashier_shifts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('invoice_number', 64);
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamp('sale_date')->useCurrent();
            $table->decimal('subtotal', 15, 4)->default(0);
            $table->decimal('discount_amount', 15, 4)->default(0);
            $table->decimal('tax_amount', 15, 4)->default(0);
            $table->decimal('grand_total', 15, 4)->default(0);
            $table->decimal('paid_amount', 15, 4)->default(0);
            $table->decimal('change_amount', 15, 4)->default(0);
            $table->string('payment_status', 24)->default('paid'); // paid, partially_paid, unpaid, voided
            $table->string('status', 24)->default('completed'); // completed, held, voided, returned, partially_returned
            $table->text('notes')->nullable();
            $table->json('receipt_snapshot')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'invoice_number'], 'sales_tenant_inv_uq');
            $table->unique(['tenant_id', 'idempotency_key'], 'sales_tenant_idemp_uq');
            $table->index(['tenant_id', 'branch_id', 'sale_date'], 'sales_tenant_branch_date_idx');
            $table->index(['tenant_id', 'user_id', 'sale_date'], 'sales_tenant_user_date_idx');
        });

        Schema::connection('operational')->create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('product_name_snapshot', 180);
            $table->string('sku_snapshot', 80);
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 4);
            // Snapshot HPP Moving Average pada saat transaksi untuk laporan laba kotor
            $table->decimal('unit_cost_snapshot', 15, 4)->default(0);
            $table->decimal('discount_amount', 15, 4)->default(0);
            $table->decimal('subtotal', 15, 4);
            $table->decimal('total', 15, 4);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'sale_id'], 'si_tenant_sale_idx');
            $table->index(['tenant_id', 'product_variant_id'], 'si_tenant_var_idx');
        });

        Schema::connection('operational')->create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->decimal('amount', 15, 4);
            $table->decimal('tender_amount', 15, 4);
            $table->decimal('change_amount', 15, 4)->default(0);
            $table->string('reference_number', 120)->nullable();
            $table->string('status', 24)->default('completed'); // completed, voided, refunded
            $table->timestamp('paid_at')->useCurrent();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'sale_id'], 'pay_tenant_sale_idx');
        });

        Schema::connection('operational')->create('held_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('hold_code', 48);
            $table->json('cart_payload');
            $table->text('notes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'hold_code'], 'ht_tenant_code_uq');
            $table->index(['tenant_id', 'branch_id'], 'ht_tenant_branch_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('held_transactions');
        Schema::connection('operational')->dropIfExists('payments');
        Schema::connection('operational')->dropIfExists('sale_items');
        Schema::connection('operational')->dropIfExists('sales');
        Schema::connection('operational')->dropIfExists('cash_movements');
        Schema::connection('operational')->dropIfExists('cashier_shifts');
        Schema::connection('operational')->dropIfExists('cash_registers');
        Schema::connection('operational')->dropIfExists('payment_methods');
    }
};
