<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 100);
            $table->string('name', 150);
            $table->enum('channel', ['in_app', 'email', 'whatsapp', 'push']);
            $table->string('subject', 255)->nullable();
            $table->text('content_template');
            $table->json('available_variables')->nullable();
            $table->boolean('is_system_standard')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'slug', 'channel'], 'uq_notif_tpl_tenant_slug_channel');
            $table->index(['tenant_id', 'is_active'], 'idx_notif_tpl_tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_templates');
    }
};