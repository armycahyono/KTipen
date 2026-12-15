<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->date('date');
            $table->integer('total_orders')->default(0);
            $table->decimal('gross_sales', 20, 4)->default(0.0000);
            $table->decimal('discounts', 20, 4)->default(0.0000);
            $table->decimal('taxes', 20, 4)->default(0.0000);
            $table->decimal('net_sales', 20, 4)->default(0.0000);
            $table->decimal('cogs', 20, 4)->default(0.0000);
            $table->decimal('gross_profit', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->unique(['branch_id', 'date'], 'uq_ads_branch_date');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_sales');
    }
};