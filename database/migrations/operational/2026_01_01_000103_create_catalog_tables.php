<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('parent_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'slug'], 'pcat_tenant_slug_uq');
        });

        Schema::connection('operational')->create('units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('symbol', 24);
            $table->string('name', 64);
            $table->string('category', 32)->default('quantity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'symbol'], 'units_tenant_symbol_uq');
        });

        Schema::connection('operational')->create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->foreignId('base_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('product_code', 64);
            $table->string('product_name', 180);
            $table->text('description')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'product_code'], 'prod_tenant_code_uq');
            $table->index(['tenant_id', 'is_active'], 'prod_tenant_active_idx');
        });

        Schema::connection('operational')->create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('base_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('sku', 80);
            $table->string('variant_name', 180)->default('Default');
            $table->decimal('selling_price', 15, 4)->default(0);
            $table->decimal('cost_price', 15, 4)->default(0);
            $table->decimal('min_stock_qty', 15, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'sku'], 'pvar_tenant_sku_uq');
            $table->index(['tenant_id', 'product_id'], 'pvar_tenant_prod_idx');
        });

        Schema::connection('operational')->create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('barcode', 100);
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'barcode'], 'pbc_tenant_barcode_uq');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('product_barcodes');
        Schema::connection('operational')->dropIfExists('product_variants');
        Schema::connection('operational')->dropIfExists('products');
        Schema::connection('operational')->dropIfExists('units');
        Schema::connection('operational')->dropIfExists('product_categories');
    }
};
