<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('inventory_transaction_id')->constrained('inventory_transactions')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->foreignId('inventory_lot_id')->nullable()->constrained('inventory_lots')->nullOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_cost', 20, 4)->default(0.0000);
            $table->decimal('total_cost', 20, 4)->default(0.0000);
            $table->decimal('balance_after_qty', 20, 6)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'product_variant_id', 'created_at'], 'idx_iti_tenant_prod_date');
            $table->index(['inventory_transaction_id'], 'idx_iti_trx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transaction_items');
    }
};