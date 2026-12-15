<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_count_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('stock_count_id')->unique()->constrained('stock_counts')->restrictOnDelete();
            $table->string('adjustment_number', 50);
            $table->decimal('total_variance_qty', 20, 6)->default(0.000000);
            $table->decimal('total_variance_cost', 20, 4)->default(0.0000);
            $table->string('status', 50)->default('posted'); // posted, reversed
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'adjustment_number']);
            $table->index(['tenant_id', 'stock_count_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_adjustments');
    }
};