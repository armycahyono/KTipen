<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('report_definition_id')->constrained('report_definitions')->restrictOnDelete();
            $table->string('snapshot_name', 150);
            $table->string('period_key', 50); // e.g. 2026-Q1, 2026-01
            $table->dateTime('generated_at');
            $table->json('data_payload');
            $table->string('checksum', 64)->nullable();
            $table->foreignId('generated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'period_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_snapshots');
    }
};