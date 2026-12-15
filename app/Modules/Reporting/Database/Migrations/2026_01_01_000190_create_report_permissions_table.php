<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('report_definition_id')->constrained('report_definitions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->boolean('can_view')->default(true);
            $table->boolean('can_export')->default(true);
            $table->boolean('can_schedule')->default(false);
            $table->timestamps();

            $table->unique(['report_definition_id', 'role_id'], 'uq_rp_report_role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_permissions');
    }
};