<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('purchase_quotation_id')->constrained('purchase_quotations')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 4)->default(0.0000);
            $table->decimal('discount_percent', 8, 4)->default(0.0000);
            $table->decimal('subtotal', 20, 4)->default(0.0000);
            $table->integer('lead_time_days')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['purchase_quotation_id'], 'idx_pqi_pq_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_quotation_items');
    }
};