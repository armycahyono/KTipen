<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('saas_invoices') && !Schema::hasColumn('saas_invoices', 'addon_payload')) {
            Schema::table('saas_invoices', function (Blueprint $table) {
                $table->json('addon_payload')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('saas_invoices') && Schema::hasColumn('saas_invoices', 'addon_payload')) {
            Schema::table('saas_invoices', function (Blueprint $table) {
                $table->dropColumn('addon_payload');
            });
        }
    }
};
