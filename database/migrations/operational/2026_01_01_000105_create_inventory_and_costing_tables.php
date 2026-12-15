<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->decimal('on_hand_qty', 15, 4)->default(0);
            $table->decimal('reserved_qty', 15, 4)->default(0);
            $table->decimal('available_qty', 15, 4)->default(0);
            $table->decimal('min_stock_qty', 15, 4)->default(0);
            $table->decimal('reorder_point_qty', 15, 4)->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'warehouse_id', 'product_variant_id'], 'ib_tenant_wh_var_uq');
            $table->index(['tenant_id', 'product_variant_id'], 'ib_tenant_var_idx');
        });

        // Moving Average Cost (MAC) per gudang & varian
        Schema::connection('operational')->create('inventory_cost_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->decimal('on_hand_qty', 15, 4)->default(0);
            $table->decimal('average_unit_cost', 15, 4)->default(0);
            $table->decimal('total_inventory_value', 18, 4)->default(0);
            $table->decimal('last_unit_cost', 15, 4)->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'warehouse_id', 'product_variant_id'], 'icb_tenant_wh_var_uq');
        });

        // Stock Ledger Header
        Schema::connection('operational')->create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('transaction_number', 64);
            // opening_stock, purchase_receipt, sale, sale_void, sale_return, adjustment, transfer_out, transfer_in
            $table->string('transaction_type', 32);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('transaction_date')->useCurrent();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'transaction_number'], 'itx_tenant_num_uq');
            $table->index(['tenant_id', 'warehouse_id', 'transaction_date'], 'itx_tenant_wh_date_idx');
            $table->index(['tenant_id', 'reference_type', 'reference_id'], 'itx_tenant_ref_idx');
        });

        // Stock Ledger Items
        Schema::connection('operational')->create('inventory_transaction_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('inventory_transaction_id')->constrained('inventory_transactions')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity_delta', 15, 4);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->decimal('balance_after', 15, 4)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'product_variant_id'], 'itxi_tenant_var_idx');
        });

        // Stock Transfer antar gudang
        Schema::connection('operational')->create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('transfer_number', 64);
            $table->foreignId('source_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('destination_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('status', 24)->default('draft'); // draft, approved, in_transit, received, cancelled
            $table->date('transfer_date');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'transfer_number'], 'st_tenant_num_uq');
            $table->index(['tenant_id', 'status'], 'st_tenant_status_idx');
        });

        Schema::connection('operational')->create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('requested_qty', 15, 4);
            $table->decimal('shipped_qty', 15, 4)->default(0);
            $table->decimal('received_qty', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('stock_transfer_items');
        Schema::connection('operational')->dropIfExists('stock_transfers');
        Schema::connection('operational')->dropIfExists('inventory_transaction_items');
        Schema::connection('operational')->dropIfExists('inventory_transactions');
        Schema::connection('operational')->dropIfExists('inventory_cost_balances');
        Schema::connection('operational')->dropIfExists('inventory_balances');
    }
};
