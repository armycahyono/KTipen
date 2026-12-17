<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('outbound_webhooks') && Schema::hasColumn('outbound_webhooks', 'secret_key')) {
            Schema::table('outbound_webhooks', function (Blueprint $table) {
                $table->text('secret_key')->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('outbound_webhooks') && Schema::hasColumn('outbound_webhooks', 'secret_key')) {
            Schema::table('outbound_webhooks', function (Blueprint $table) {
                $table->string('secret_key', 100)->change();
            });
        }
    }
};
