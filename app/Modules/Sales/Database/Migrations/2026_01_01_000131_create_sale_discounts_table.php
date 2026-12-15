<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->nullable()->constrained('sale_items')->cascadeOnDelete();
            $table->string('discount_type', 50); // percentage, fixed, coupon, loyalty, promotion
            $table->string('name', 100);
            $table->decimal('rate', 8, 4)->default(0.0000);
            $table->decimal('amount', 20, 4);
            $table->string('coupon_code', 50)->nullable();
            $table->timestamps();

            $table->index(['sale_id'], 'idx_sd_sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_discounts');
    }
};