<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('outbound_webhook_id')->constrained('outbound_webhooks')->cascadeOnDelete();
            $table->string('event_name', 100);
            $table->string('idempotency_key', 64);
            $table->json('payload');
            $table->integer('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->unsignedTinyInteger('attempt_count')->default(1);
            $table->enum('delivery_status', ['pending', 'success', 'failed', 'retrying'])->default('pending');
            $table->timestamp('next_retry_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['outbound_webhook_id', 'idempotency_key'], 'uq_wh_delivery_idempotency');
            $table->index(['delivery_status', 'next_retry_at'], 'idx_wh_delivery_retry');
            $table->index(['tenant_id', 'created_at'], 'idx_wh_delivery_tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};