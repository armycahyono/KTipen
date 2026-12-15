<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->decimal('system_qty', 20, 6)->default(0.000000);
            $table->decimal('counted_qty', 20, 6)->default(0.000000);
            $table->decimal('variance_qty', 20, 6)->default(0.000000);
            $table->decimal('unit_cost', 20, 4)->default(0.0000);
            $table->decimal('variance_cost', 20, 4)->default(0.0000);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['stock_count_id'], 'idx_sci_count');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_items');
    }
};