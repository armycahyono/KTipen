<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_item_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items')->cascadeOnDelete();
            $table->string('tax_name', 100);
            $table->decimal('tax_rate', 8, 4);
            $table->decimal('tax_amount', 20, 4);
            $table->boolean('is_inclusive')->default(false);
            $table->timestamps();

            $table->index(['sale_item_id'], 'idx_sit_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_item_taxes');
    }
};