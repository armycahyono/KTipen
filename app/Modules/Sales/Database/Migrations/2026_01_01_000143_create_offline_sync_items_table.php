<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_sync_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('offline_sync_batch_id')->constrained('offline_sync_batches')->cascadeOnDelete();
            $table->char('item_uuid', 36);
            $table->string('entity_type', 50); // sale, payment, cash_movement
            $table->string('status', 50)->default('pending'); // pending, success, failed, conflict
            $table->json('payload');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('resolved_entity_id')->nullable();
            $table->timestamps();

            $table->unique(['offline_sync_batch_id', 'item_uuid'], 'uq_osi_batch_uuid');
            $table->index(['item_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_items');
    }
};