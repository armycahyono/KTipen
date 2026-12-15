<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->date('date');
            $table->integer('footfall')->default(0);
            $table->decimal('conversion_rate', 8, 4)->default(0.0000);
            $table->decimal('average_basket_size', 20, 4)->default(0.0000);
            $table->decimal('total_revenue', 20, 4)->default(0.0000);
            $table->timestamps();

            $table->unique(['branch_id', 'date'], 'uq_adb_branch_date');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_branches');
    }
};