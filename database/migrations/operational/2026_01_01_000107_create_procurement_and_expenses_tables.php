<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('po_number', 64);
            $table->date('po_date');
            $table->date('expected_date')->nullable();
            $table->decimal('total_amount', 15, 4)->default(0);
            $table->string('status', 24)->default('draft'); // draft, approved, partially_received, fully_received, cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'po_number'], 'po_tenant_num_uq');
            $table->index(['tenant_id', 'status'], 'po_tenant_status_idx');
        });

        Schema::connection('operational')->create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('ordered_qty', 15, 4);
            $table->decimal('received_qty', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('subtotal', 15, 4);
            $table->timestamps();
        });

        Schema::connection('operational')->create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('receipt_number', 64);
            $table->string('delivery_order_number', 80)->nullable();
            $table->date('received_date');
            $table->decimal('total_amount', 15, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_number'], 'gr_tenant_num_uq');
            $table->index(['tenant_id', 'received_date'], 'gr_tenant_date_idx');
        });

        Schema::connection('operational')->create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('received_qty', 15, 4);
            $table->decimal('rejected_qty', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('subtotal', 15, 4);
            $table->timestamps();
        });

        Schema::connection('operational')->create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'expcat_tenant_code_uq');
        });

        Schema::connection('operational')->create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('expense_number', 64);
            $table->date('expense_date');
            $table->decimal('amount', 15, 4);
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'expense_number'], 'exp_tenant_num_uq');
            $table->index(['tenant_id', 'branch_id', 'expense_date'], 'exp_tenant_branch_date_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('expenses');
        Schema::connection('operational')->dropIfExists('expense_categories');
        Schema::connection('operational')->dropIfExists('goods_receipt_items');
        Schema::connection('operational')->dropIfExists('goods_receipts');
        Schema::connection('operational')->dropIfExists('purchase_order_items');
        Schema::connection('operational')->dropIfExists('purchase_orders');
    }
};
