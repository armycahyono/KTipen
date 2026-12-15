<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenants') || !Schema::hasTable('subscription_plans') || !Schema::hasTable('tenant_subscriptions')) {
            return;
        }

        $starterId = DB::table('subscription_plans')->where('code', 'STARTER')->value('id');
        if (!$starterId) {
            return;
        }

        $demoSimpleIds = DB::table('tenants')
            ->where('slug', 'salampos-demo-simple')
            ->orWhere('business_code', 'DEMO-SIMPLE')
            ->pluck('id')
            ->all();

        if (!empty($demoSimpleIds)) {
            DB::table('tenant_subscriptions')
                ->whereIn('tenant_id', $demoSimpleIds)
                ->whereIn('status', ['active', 'trial'])
                ->update([
                    'subscription_plan_id' => $starterId,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Non-destruktif
    }
};
