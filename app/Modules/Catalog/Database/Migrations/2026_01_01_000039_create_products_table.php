<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_category_id')->constrained('product_categories')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('product_code', 50);
            $table->string('product_name', 200);
            $table->string('slug', 220);
            $table->enum('product_type', ['goods', 'service', 'raw_material', 'package'])->default('goods');
            $table->text('description')->nullable();
            $table->boolean('has_variants')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'product_code'], 'uq_product_tenant_code');
            $table->index(['tenant_id', 'product_category_id'], 'idx_product_tenant_cat');
            $table->index(['tenant_id', 'brand_id'], 'idx_product_tenant_brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};