<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('min_quantity', 15, 4)->default(1);
            $table->decimal('max_quantity', 15, 4)->nullable();
            $table->decimal('unit_price', 15, 4);
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->timestamps();

            $table->index(['price_list_id', 'product_variant_id', 'unit_id'], 'idx_pli_lookup');
            $table->index(['tenant_id', 'product_variant_id'], 'idx_pli_tenant_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};