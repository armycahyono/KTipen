<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('on_hand_qty', 20, 6)->default(0.000000);
            $table->decimal('reserved_qty', 20, 6)->default(0.000000);
            $table->decimal('available_qty', 20, 6)->default(0.000000);
            $table->decimal('min_stock_qty', 20, 6)->default(0.000000);
            $table->decimal('max_stock_qty', 20, 6)->nullable();
            $table->decimal('reorder_point_qty', 20, 6)->default(0.000000);
            $table->timestamps();

            $table->unique(['warehouse_id', 'warehouse_location_id', 'product_variant_id'], 'uq_inv_bal_wh_loc_var');
            $table->index(['tenant_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_balances');
    }
};