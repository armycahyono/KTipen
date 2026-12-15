<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_terminals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('terminal_code', 50);
            $table->string('terminal_name', 100);
            $table->string('device_identifier', 150)->unique();
            $table->enum('status', ['active', 'inactive', 'blocked'])->default('active')->index();
            $table->dateTime('last_sync_at')->nullable();
            $table->dateTime('registered_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'terminal_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_terminals');
    }
};