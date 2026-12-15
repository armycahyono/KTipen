<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_plans') && !Schema::hasColumn('subscription_plans', 'sort_order')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                $table->unsignedInteger('sort_order')->default(0)->after('is_active');
            });

            $order = ['TRIAL' => 0, 'STARTER' => 1, 'PRO' => 2, 'BUSINESS' => 3, 'ENTERPRISE' => 4];
            foreach ($order as $code => $pos) {
                DB::table('subscription_plans')->where('code', $code)->update(['sort_order' => $pos]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'sort_order')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                $table->dropColumn('sort_order');
            });
        }
    }
};
