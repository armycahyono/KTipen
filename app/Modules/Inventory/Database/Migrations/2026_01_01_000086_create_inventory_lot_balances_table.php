<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_lot_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('inventory_lot_id')->constrained('inventory_lots')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->decimal('quantity', 20, 6)->default(0.000000);
            $table->decimal('reserved_qty', 20, 6)->default(0.000000);
            $table->timestamps();

            $table->unique(['inventory_lot_id', 'warehouse_location_id'], 'uq_lot_bal_lot_loc');
            $table->index(['tenant_id', 'inventory_lot_id', 'warehouse_id'], 'idx_ilb_tenant_lot_wh');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_lot_balances');
    }
};