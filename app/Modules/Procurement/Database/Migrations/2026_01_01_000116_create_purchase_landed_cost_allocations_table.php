<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_landed_cost_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('purchase_landed_cost_id');
            $table->foreignId('goods_receipt_item_id');
            $table->decimal('allocated_amount', 20, 4);
            $table->timestamps();

            $table->foreign('purchase_landed_cost_id', 'fk_plca_cost_id')->references('id')->on('purchase_landed_costs')->cascadeOnDelete();
            $table->foreign('goods_receipt_item_id', 'fk_plca_item_id')->references('id')->on('goods_receipt_items')->restrictOnDelete();

            $table->index(['purchase_landed_cost_id'], 'idx_plca_plc_id');
            $table->index(['goods_receipt_item_id'], 'idx_plca_gri_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_landed_cost_allocations');
    }
};