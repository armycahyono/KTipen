<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_plans') || Schema::hasColumn('subscription_plans', 'is_available_for_new')) {
            return;
        }

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->boolean('is_available_for_new')->default(true)->after('is_active');
            $table->index(['is_active', 'is_available_for_new']);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('subscription_plans') || !Schema::hasColumn('subscription_plans', 'is_available_for_new')) {
            return;
        }

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'is_available_for_new']);
            $table->dropColumn('is_available_for_new');
        });
    }
};
