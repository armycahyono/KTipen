<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_plans')) {
            return;
        }

        $pro = DB::table('subscription_plans')->where('code', 'PRO')->first();
        if (!$pro) {
            return;
        }

        $business = DB::table('subscription_plans')->where('code', 'BUSINESS')->first();
        if (!$business) {
            return;
        }

        DB::transaction(function () use ($pro, $business) {
            $now = now();

            // 1. Migrasi seluruh tenant_subscriptions dari PRO -> BUSINESS
            if (Schema::hasTable('tenant_subscriptions')) {
                DB::table('tenant_subscriptions')
                    ->where('subscription_plan_id', $pro->id)
                    ->update([
                        'subscription_plan_id' => $business->id,
                        'updated_at' => $now,
                    ]);
            }

            // 2. Lepas referensi dangling pada saas_invoices tanpa mengubah nominal/snapshot historis
            if (Schema::hasTable('saas_invoices')) {
                DB::table('saas_invoices')
                    ->where('subscription_plan_id', $pro->id)
                    ->update([
                        'subscription_plan_id' => null,
                        'updated_at' => $now,
                    ]);
            }

            // 3. Hapus paket PRO (plan_entitlements, plan_features, plan_modules otomatis cascade)
            DB::table('subscription_plans')->where('id', $pro->id)->delete();
        });
    }

    public function down(): void
    {
        // Migrasi paket PRO -> BUSINESS bersifat final.
    }
};
