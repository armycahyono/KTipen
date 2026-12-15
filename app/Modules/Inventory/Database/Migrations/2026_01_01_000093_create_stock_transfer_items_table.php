<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('requested_qty', 20, 6);
            $table->decimal('shipped_qty', 20, 6)->default(0.000000);
            $table->decimal('received_qty', 20, 6)->default(0.000000);
            $table->decimal('unit_cost', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->index(['stock_transfer_id'], 'idx_sti_transfer');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
    }
};