<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('event_id', 64)->nullable()->index();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 100);
            $table->string('aggregate_id', 100);
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->json('payload');
            $table->enum('status', ['pending', 'processing', 'published', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['status', 'attempts', 'created_at'], 'idx_outbox_publish');
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id'], 'idx_outbox_aggregate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_outbox');
    }
};