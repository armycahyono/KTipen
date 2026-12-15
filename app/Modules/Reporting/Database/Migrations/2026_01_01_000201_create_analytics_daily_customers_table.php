<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_group_id')->constrained('customer_groups')->cascadeOnDelete();
            $table->date('date');
            $table->integer('active_customers_count')->default(0);
            $table->integer('new_customers_count')->default(0);
            $table->decimal('total_spend', 20, 4)->default(0.0000);
            $table->decimal('average_order_value', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->unique(['branch_id', 'customer_group_id', 'date'], 'uq_adc_b_cg_d');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_customers');
    }
};