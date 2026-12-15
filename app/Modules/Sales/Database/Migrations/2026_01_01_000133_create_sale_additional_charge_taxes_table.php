<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_additional_charge_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sale_additional_charge_id');
            $table->string('tax_name', 100);
            $table->decimal('tax_rate', 8, 4);
            $table->decimal('tax_amount', 20, 4);
            $table->timestamps();

            $table->foreign('sale_additional_charge_id', 'fk_sact_charge_id')->references('id')->on('sale_additional_charges')->cascadeOnDelete();
            $table->index(['sale_additional_charge_id'], 'idx_sact_charge_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_additional_charge_taxes');
    }
};