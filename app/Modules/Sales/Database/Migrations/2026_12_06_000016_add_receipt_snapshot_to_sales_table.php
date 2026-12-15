<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales') || Schema::hasColumn('sales', 'receipt_snapshot')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->json('receipt_snapshot')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales') || !Schema::hasColumn('sales', 'receipt_snapshot')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('receipt_snapshot');
        });
    }
};
