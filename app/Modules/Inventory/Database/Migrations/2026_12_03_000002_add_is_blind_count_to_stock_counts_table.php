<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('stock_counts', 'is_blind_count')) {
            Schema::table('stock_counts', function (Blueprint $table) {
                $table->boolean('is_blind_count')->default(false)->after('count_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_counts', 'is_blind_count')) {
            Schema::table('stock_counts', function (Blueprint $table) {
                $table->dropColumn('is_blind_count');
            });
        }
    }
};
