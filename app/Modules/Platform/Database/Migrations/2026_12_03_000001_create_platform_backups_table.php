<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 255);
            $table->string('disk', 50)->default('local');
            $table->string('path', 500);
            $table->enum('type', ['manual', 'scheduled', 'pre_restore'])->default('manual');
            $table->enum('status', ['completed', 'failed'])->default('completed');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->unsignedInteger('tables_count')->default(0);
            $table->string('notes', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'idx_platform_backups_status_created');
            $table->index(['type', 'created_at'], 'idx_platform_backups_type_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_backups');
    }
};
