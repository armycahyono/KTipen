<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_cost_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('total_quantity', 20, 6)->default(0.000000);
            $table->decimal('total_value', 20, 4)->default(0.0000);
            $table->decimal('moving_average_cost', 20, 4)->default(0.0000);
            $table->dateTime('last_calculated_at')->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_variant_id'], 'uq_icb_wh_prod');
            $table->index(['tenant_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_balances');
    }
};