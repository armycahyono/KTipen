<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_refresh_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('pipeline_name', 100);
            $table->string('status', 50)->default('success'); // success, failed, running
            $table->integer('records_processed')->default(0);
            $table->integer('duration_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'pipeline_name', 'started_at'], 'idx_arl_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_refresh_logs');
    }
};