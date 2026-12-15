<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('addon_entitlements')) {
            Schema::table('addon_entitlements', function (Blueprint $table) {
                $table->dropForeign(['addon_product_id']);
                $table->foreign('addon_product_id')
                    ->references('id')
                    ->on('addon_products')
                    ->restrictOnDelete();
            });
        }

        if (Schema::hasTable('addon_dependencies')) {
            Schema::table('addon_dependencies', function (Blueprint $table) {
                $table->dropForeign(['addon_product_id']);
                $table->foreign('addon_product_id')
                    ->references('id')
                    ->on('addon_products')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('addon_entitlements')) {
            Schema::table('addon_entitlements', function (Blueprint $table) {
                $table->dropForeign(['addon_product_id']);
                $table->foreign('addon_product_id')
                    ->references('id')
                    ->on('addon_products')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('addon_dependencies')) {
            Schema::table('addon_dependencies', function (Blueprint $table) {
                $table->dropForeign(['addon_product_id']);
                $table->foreign('addon_product_id')
                    ->references('id')
                    ->on('addon_products')
                    ->cascadeOnDelete();
            });
        }
    }
};
