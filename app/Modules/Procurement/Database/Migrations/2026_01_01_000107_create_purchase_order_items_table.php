<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('ordered_qty', 20, 6);
            $table->decimal('received_qty', 20, 6)->default(0.000000);
            $table->decimal('billed_qty', 20, 6)->default(0.000000);
            $table->decimal('unit_price', 20, 4)->default(0.0000);
            $table->decimal('discount_percent', 8, 4)->default(0.0000);
            $table->decimal('discount_amount', 20, 4)->default(0.0000);
            $table->decimal('tax_rate', 8, 4)->default(0.0000);
            $table->decimal('tax_amount', 20, 4)->default(0.0000);
            $table->decimal('subtotal', 20, 4)->default(0.0000);
            $table->decimal('total', 20, 4)->default(0.0000);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['purchase_order_id'], 'idx_poi_po_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};