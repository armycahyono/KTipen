<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('variant_name', 150);
            $table->string('sku', 100);
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->enum('cost_method', ['moving_average', 'fifo', 'standard'])->default('moving_average');
            $table->boolean('is_default')->default(false);
            $table->decimal('weight', 10, 3)->default(0);
            $table->decimal('length', 10, 2)->default(0);
            $table->decimal('width', 10, 2)->default(0);
            $table->decimal('height', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'sku'], 'uq_variant_tenant_sku');
            $table->index(['tenant_id', 'product_id'], 'idx_variant_tenant_product');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};