<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('unit_name', 50);
            $table->string('unit_symbol', 15);
            $table->enum('unit_category', ['quantity', 'weight', 'volume', 'length', 'area', 'time'])->default('quantity');
            $table->unsignedTinyInteger('decimal_places')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'unit_symbol'], 'uq_unit_tenant_symbol');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};