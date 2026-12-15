<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('supplier_product_code', 100)->nullable();
            $table->string('supplier_product_name', 150)->nullable();
            $table->decimal('last_purchase_price', 20, 4)->default(0.0000);
            $table->date('last_purchase_date')->nullable();
            $table->decimal('min_order_qty', 20, 6)->default(1.000000);
            $table->integer('lead_time_days')->default(0);
            $table->boolean('is_primary_supplier')->default(false);
            $table->timestamps();

            $table->unique(['supplier_id', 'product_variant_id'], 'uq_spp_sup_var');
            $table->index(['tenant_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_prices');
    }
};