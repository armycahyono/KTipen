<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_composition_id')->constrained('product_compositions')->cascadeOnDelete();
            $table->string('version', 20)->default('1.0');
            $table->decimal('output_quantity', 15, 4)->default(1);
            $table->foreignId('output_unit_id')->constrained('units')->restrictOnDelete();
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('product_composition_id', 'idx_pr_composition');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_recipes');
    }
};