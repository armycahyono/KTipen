<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_inventory_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('closing_quantity', 20, 6)->default(0.000000);
            $table->decimal('unit_cost', 20, 4)->default(0.0000);
            $table->decimal('total_valuation', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_variant_id', 'date'], 'uq_ais_w_pv_d');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_inventory_snapshots');
    }
};