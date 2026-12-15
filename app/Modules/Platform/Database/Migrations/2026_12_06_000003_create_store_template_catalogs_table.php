<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('store_template_catalogs')) {
            Schema::create('store_template_catalogs', function (Blueprint $table) {
                $table->id();
                $table->string('template_key', 64)->unique();
                $table->boolean('is_available')->default(true)->index();
                $table->boolean('is_featured')->default(false)->index();
                $table->unsignedInteger('sort_order')->default(100)->index();
                $table->string('catalog_category', 64)->default('general')->index();
                $table->string('badge_label', 60)->nullable();
                $table->text('marketing_description')->nullable();
                $table->string('thumbnail_url', 500)->nullable();
                $table->json('preview_images')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_template_catalogs');
    }
};
