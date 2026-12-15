<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('quantity_sold', 20, 6)->default(0.000000);
            $table->decimal('gross_sales', 20, 4)->default(0.0000);
            $table->decimal('discounts', 20, 4)->default(0.0000);
            $table->decimal('net_sales', 20, 4)->default(0.0000);
            $table->decimal('cogs', 20, 4)->default(0.0000);
            $table->decimal('profit', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->unique(['branch_id', 'product_variant_id', 'date'], 'uq_adp_b_pv_d');
            $table->index(['tenant_id', 'product_variant_id', 'date'], 'idx_adp_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_products');
    }
};