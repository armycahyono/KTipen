<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_channel_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedBigInteger('online_store_id')->nullable()->index();
            $table->unsignedBigInteger('sales_channel_account_id')->nullable()->index();
            $table->string('channel_title', 255);
            $table->text('channel_description')->nullable();
            $table->string('channel_slug', 255)->nullable();
            $table->string('external_product_id', 100)->nullable();
            $table->enum('listing_status', ['draft', 'published', 'archived'])->default('published');
            $table->timestamps();

            $table->index(['tenant_id', 'product_variant_id'], 'idx_pcl_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_channel_listings');
    }
};