<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_recipe_id')->constrained('product_recipes')->cascadeOnDelete();
            $table->foreignId('component_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('wastage_percentage', 5, 2)->default(0);
            $table->timestamps();

            $table->index('product_recipe_id', 'idx_pri_recipe');
            $table->index('component_variant_id', 'idx_pri_component');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_recipe_items');
    }
};