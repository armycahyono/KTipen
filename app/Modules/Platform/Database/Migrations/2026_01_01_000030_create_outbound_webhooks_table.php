<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('target_url', 500);
            $table->string('secret_key', 100);
            $table->json('subscribed_events');
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('retry_limit')->default(5);
            $table->unsignedTinyInteger('timeout_seconds')->default(10);
            $table->json('headers')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'is_active'], 'idx_outbound_wh_tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_webhooks');
    }
};