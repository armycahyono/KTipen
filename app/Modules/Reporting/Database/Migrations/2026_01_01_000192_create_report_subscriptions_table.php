<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('report_schedule_id')->constrained('report_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('delivery_channel', 50)->default('email'); // email, webhook
            $table->string('recipient_target', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['report_schedule_id', 'user_id', 'delivery_channel'], 'uq_rs_sched_user_chan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_subscriptions');
    }
};