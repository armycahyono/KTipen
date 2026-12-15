<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_entitlements')) {
            DB::table('plan_entitlements')
                ->where('entitlement_key', 'billing_tiers')
                ->delete();
        }
    }

    public function down(): void
    {
        // Non-destruktif; harga tahunan bersumber dari subscription_plans.price_yearly.
    }
};
