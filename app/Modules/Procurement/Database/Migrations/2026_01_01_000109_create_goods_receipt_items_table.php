<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('inventory_lot_id')->nullable()->constrained('inventory_lots')->nullOnDelete();
            $table->decimal('received_qty', 20, 6);
            $table->decimal('accepted_qty', 20, 6);
            $table->decimal('rejected_qty', 20, 6)->default(0.000000);
            $table->decimal('unit_cost', 20, 4)->default(0.0000);
            $table->decimal('total_cost', 20, 4)->default(0.0000);
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['goods_receipt_id'], 'idx_gri_gr_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
    }
};