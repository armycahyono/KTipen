<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_landed_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->restrictOnDelete();
            $table->string('cost_type', 50); // freight, customs, insurance, handling, other
            $table->string('cost_name', 150);
            $table->decimal('amount', 20, 4);
            $table->string('allocation_method', 50)->default('value'); // value, quantity, weight, volume
            $table->timestamps();

            $table->index(['goods_receipt_id'], 'idx_plc_gr_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_landed_costs');
    }
};