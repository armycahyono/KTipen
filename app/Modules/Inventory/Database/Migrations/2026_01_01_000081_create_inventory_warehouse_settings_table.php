<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_warehouse_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->unique()->constrained('warehouses')->cascadeOnDelete();
            $table->boolean('is_negative_stock_allowed')->default(false);
            $table->boolean('enable_bin_locations')->default(false);
            $table->boolean('enforce_lot_serial')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_warehouse_settings');
    }
};