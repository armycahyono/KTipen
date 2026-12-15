<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('title', 255);
            $table->text('body');
            $table->enum('category', ['sales', 'inventory', 'finance', 'approval', 'security', 'system']);
            $table->enum('channel', ['in_app', 'email', 'whatsapp', 'push'])->default('in_app');
            $table->string('action_url', 255)->nullable();
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->enum('delivery_status', ['pending', 'sent', 'delivered', 'failed'])->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->string('external_message_id', 191)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'is_read'], 'idx_sys_notif_tenant_user_read');
            $table->index(['tenant_id', 'created_at'], 'idx_sys_notif_created');
            $table->index(['delivery_status', 'channel'], 'idx_sys_notif_delivery');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_notifications');
    }
};