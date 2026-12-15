<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_additional_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('charge_type', 50); // service_charge, delivery_fee, packing_fee
            $table->string('name', 100);
            $table->decimal('rate', 8, 4)->default(0.0000);
            $table->decimal('amount', 20, 4);
            $table->boolean('is_taxable')->default(true);
            $table->timestamps();

            $table->index(['sale_id'], 'idx_sac_sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_additional_charges');
    }
};