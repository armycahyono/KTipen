<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('addon_products')) {
            Schema::create('addon_products', function (Blueprint $table) {
                $table->id();
                $table->string('addon_code', 50)->unique();
                $table->string('name', 150);
                $table->text('description')->nullable();
                $table->enum('addon_type', ['functional', 'capacity'])->index('idx_addon_products_type');
                $table->string('unit', 50)->nullable();
                $table->boolean('is_active')->default(true)->index('idx_addon_products_active');
                $table->unsignedInteger('sort_order')->default(0);
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('addon_entitlements')) {
            Schema::create('addon_entitlements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('addon_product_id')
                    ->constrained('addon_products')
                    ->restrictOnDelete();
                $table->enum('entitlement_type', ['feature', 'quota'])->index('idx_addon_entitlements_type');
                $table->foreignId('feature_id')
                    ->nullable()
                    ->constrained('features')
                    ->restrictOnDelete();
                $table->string('entitlement_key', 100);
                $table->decimal('entitlement_value', 16, 4)->nullable();
                $table->string('unit', 50)->nullable();
                $table->timestamps();

                $table->unique(
                    ['addon_product_id', 'entitlement_type', 'entitlement_key'],
                    'addon_entitlements_unique_key'
                );
            });
        }

        if (!Schema::hasTable('addon_dependencies')) {
            Schema::create('addon_dependencies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('addon_product_id')
                    ->constrained('addon_products')
                    ->restrictOnDelete();
                $table->foreignId('required_addon_product_id')
                    ->constrained('addon_products')
                    ->restrictOnDelete();
                $table->enum('dependency_type', ['requires', 'recommended'])->default('requires');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique(
                    ['addon_product_id', 'required_addon_product_id'],
                    'addon_dependencies_unique_pair'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_dependencies');
        Schema::dropIfExists('addon_entitlements');
        Schema::dropIfExists('addon_products');
    }
};
