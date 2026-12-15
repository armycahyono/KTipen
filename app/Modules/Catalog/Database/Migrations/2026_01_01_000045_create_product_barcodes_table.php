<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('barcode', 100);
            $table->string('barcode_type', 30)->default('EAN13');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'barcode'], 'uq_barcode_tenant');
            $table->index(['tenant_id', 'product_variant_id', 'unit_id'], 'idx_barcode_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_barcodes');
    }
};