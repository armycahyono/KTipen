<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->string('trigger_event', 100);
            $table->json('conditions_json');
            $table->json('actions_json');
            $table->boolean('is_active')->default(true);
            $table->integer('execution_order')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'trigger_event', 'is_active'], 'idx_auto_rule_tenant_trigger');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_rules');
    }
};