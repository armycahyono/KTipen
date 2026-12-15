<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('landing_page_versions')) {
            Schema::create('landing_page_versions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('version_number')->unique();
                $table->string('status', 24)->default('draft')->index(); // draft | published | archived
                $table->string('label', 120)->nullable();
                $table->json('content');
                $table->json('seo_snapshot')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->unsignedBigInteger('published_by')->nullable()->index();
                $table->timestamp('published_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('landing_page_settings')) {
            Schema::create('landing_page_settings', function (Blueprint $table) {
                $table->id();
                $table->string('locale', 10)->unique(); // id | en
                $table->string('page_title', 255);
                $table->string('meta_description', 500)->nullable();
                $table->string('meta_keywords', 500)->nullable();
                $table->string('og_title', 255)->nullable();
                $table->string('og_description', 500)->nullable();
                $table->string('og_image', 500)->nullable();
                $table->unsignedBigInteger('published_version_id')->nullable()->index();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('published_version_id')
                    ->references('id')
                    ->on('landing_page_versions')
                    ->nullOnDelete();
            });
        }

        if (!Schema::hasTable('landing_page_media')) {
            Schema::create('landing_page_media', function (Blueprint $table) {
                $table->id();
                $table->string('disk', 32)->default('public');
                $table->string('path', 500);
                $table->string('url', 500);
                $table->string('original_name', 255);
                $table->string('mime_type', 100);
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_page_media');
        Schema::dropIfExists('landing_page_settings');
        Schema::dropIfExists('landing_page_versions');
    }
};
