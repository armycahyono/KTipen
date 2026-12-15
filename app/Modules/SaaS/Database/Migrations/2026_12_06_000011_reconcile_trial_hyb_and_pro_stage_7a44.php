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

        $now = now();

        // 1. Migrasi Tenant Demo 2888 (TRIAL -> BUSINESS) dan 2889 (TRIAL -> ENTERPRISE) tanpa mengubah histori/operasional
        $trialPlan = DB::table('subscription_plans')->where('code', 'TRIAL')->first();
        $businessPlan = DB::table('subscription_plans')->where('code', 'BUSINESS')->first();
        $enterprisePlan = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->first();

        if ($trialPlan && $businessPlan && Schema::hasTable('tenant_subscriptions')) {
            DB::table('tenant_subscriptions')
                ->where('tenant_id', 2888)
                ->where('subscription_plan_id', $trialPlan->id)
                ->update([
                    'subscription_plan_id' => $businessPlan->id,
                    'updated_at' => $now,
                ]);
        }

        if ($trialPlan && $enterprisePlan && Schema::hasTable('tenant_subscriptions')) {
            DB::table('tenant_subscriptions')
                ->where('tenant_id', 2889)
                ->where('subscription_plan_id', $trialPlan->id)
                ->update([
                    'subscription_plan_id' => $enterprisePlan->id,
                    'updated_at' => $now,
                ]);
        }

        // 2. Mapping eksplisit TRIAL di plan_features: semua fitur aktif kecuali future & partial (omnichannel.marketplace_sync)
        if ($trialPlan && Schema::hasTable('features') && Schema::hasTable('plan_features')) {
            $eligibleFeatureIds = DB::table('features')
                ->where('is_active', true)
                ->where('feature_type', '!=', 'future')
                ->where('feature_key', '!=', 'omnichannel.marketplace_sync')
                ->pluck('id');

            foreach ($eligibleFeatureIds as $featureId) {
                $exists = DB::table('plan_features')
                    ->where('subscription_plan_id', $trialPlan->id)
                    ->where('feature_id', $featureId)
                    ->exists();

                if (!$exists) {
                    DB::table('plan_features')->insert([
                        'subscription_plan_id' => $trialPlan->id,
                        'feature_id' => $featureId,
                        'is_enabled' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 3. Nonaktifkan paket uji HYB9953 (ID 108) hanya jika tidak ada tenant/subscription/invoice terkait
        $hyb9953 = DB::table('subscription_plans')->where('code', 'HYB9953')->first();
        if ($hyb9953) {
            $hasSubs = Schema::hasTable('tenant_subscriptions')
                && DB::table('tenant_subscriptions')->where('subscription_plan_id', $hyb9953->id)->exists();
            $hasInvoices = Schema::hasTable('saas_invoices')
                && DB::table('saas_invoices')->where('subscription_plan_id', $hyb9953->id)->exists();

            if (!$hasSubs && !$hasInvoices) {
                DB::table('subscription_plans')
                    ->where('id', $hyb9953->id)
                    ->update([
                        'is_active' => false,
                        'updated_at' => $now,
                    ]);
            }
        }

        // 4. Perbarui nama komersial paket PRO (ID 17) menjadi Paket Professional tanpa mengubah ID, code, harga, atau kuota
        DB::table('subscription_plans')
            ->where('id', 17)
            ->where('code', 'PRO')
            ->update([
                'name' => 'Paket Professional',
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Non-destructive catalog/subscription reconciliation.
    }
};
