<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenant_subscriptions')) {
            return;
        }

        Schema::table('tenant_subscriptions', function (Blueprint $table) {
            $table->dateTime('end_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Tidak memaksa end_date kembali NOT NULL jika sudah ada langganan FREE permanen
    }
};
