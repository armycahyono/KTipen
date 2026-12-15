<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('conversion_factor', 20, 6);
            $table->boolean('is_purchase_unit')->default(true);
            $table->boolean('is_sales_unit')->default(true);
            $table->boolean('is_default_purchase')->default(false);
            $table->boolean('is_default_sales')->default(false);
            $table->timestamps();

            $table->unique(['product_variant_id', 'unit_id'], 'uq_conv_var_unit');
            $table->index(['tenant_id', 'product_variant_id'], 'idx_conv_tenant_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_conversions');
    }
};