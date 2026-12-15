<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('features')) {
            Schema::create('features', function (Blueprint $table) {
                $table->id();
                $table->foreignId('module_id')
                    ->constrained('modules')
                    ->restrictOnDelete();
                $table->string('feature_key', 100)->unique();
                $table->string('name', 150);
                $table->text('description')->nullable();
                $table->enum('feature_type', ['core', 'plan', 'addon', 'future'])
                    ->default('plan')
                    ->index('idx_features_type');
                $table->string('unit', 50)->nullable();
                $table->boolean('is_core')->default(false)->index('idx_features_is_core');
                $table->boolean('is_active')->default(true)->index('idx_features_is_active');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['module_id', 'sort_order'], 'idx_features_module_sort');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
