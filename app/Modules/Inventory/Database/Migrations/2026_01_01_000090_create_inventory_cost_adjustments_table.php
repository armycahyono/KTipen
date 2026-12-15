<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_cost_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cost_balance_id')->constrained('inventory_cost_balances')->restrictOnDelete();
            $table->string('adjustment_number', 50);
            $table->decimal('previous_cost', 20, 4);
            $table->decimal('new_cost', 20, 4);
            $table->decimal('variance_amount', 20, 4);
            $table->string('reason', 255);
            $table->foreignId('adjusted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'adjustment_number']);
            $table->index(['tenant_id', 'cost_balance_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_adjustments');
    }
};