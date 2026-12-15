<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('lot_number', 100);
            $table->date('manufactured_date')->nullable();
            $table->date('expiration_date')->nullable();
            $table->date('received_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_variant_id', 'lot_number']);
            $table->index(['tenant_id', 'product_variant_id', 'expiration_date'], 'idx_inv_lots_prod_exp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_lots');
    }
};