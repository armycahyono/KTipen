<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_notification_reads')) {
            Schema::create('user_notification_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('notification_key', 120);
                $table->timestamp('read_at')->useCurrent();

                $table->unique(['tenant_id', 'user_id', 'notification_key'], 'uniq_user_notif_read');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_reads');
    }
};
