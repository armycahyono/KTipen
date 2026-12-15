<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('subscription_plans')) {
            $planPricing = [
                'FREE' => ['price_monthly' => 0, 'price_yearly' => 0],
                'STARTER' => ['price_monthly' => 40000, 'price_yearly' => 400000],
                'BUSINESS' => ['price_monthly' => 119000, 'price_yearly' => 1190000],
                'ENTERPRISE' => ['price_monthly' => 299000, 'price_yearly' => 2990000],
            ];

            foreach ($planPricing as $code => $cfg) {
                DB::table('subscription_plans')
                    ->where('code', $code)
                    ->update([
                        'price_monthly' => $cfg['price_monthly'],
                        'price_yearly' => $cfg['price_yearly'],
                        'updated_at' => $now,
                    ]);
            }
        }

        if (Schema::hasTable('addon_products')) {
            $addonPricing = [
                // Functional Add-ons
                'ADD-RESTO' => ['monthly' => 19000, 'yearly' => 190000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-BRANCH' => ['monthly' => 19000, 'yearly' => 190000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-WH' => ['monthly' => 19000, 'yearly' => 190000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-CRM' => ['monthly' => 19000, 'yearly' => 190000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-ACC' => ['monthly' => 39000, 'yearly' => 390000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-ECOM' => ['monthly' => 29000, 'yearly' => 290000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-REPORT' => ['monthly' => 19000, 'yearly' => 190000, 'active' => true, 'sellable' => true, 'impl' => null],
                'ADD-MKT' => ['monthly' => 0, 'yearly' => 0, 'active' => null, 'sellable' => false, 'impl' => null],
                'ADD-AUTO' => ['monthly' => 0, 'yearly' => 0, 'active' => false, 'sellable' => false, 'impl' => null],
                'ADD-API' => ['monthly' => 0, 'yearly' => 0, 'active' => false, 'sellable' => false, 'impl' => null],

                // Capacity Add-ons
                'CAP-BRANCH' => ['monthly' => 15000, 'yearly' => 150000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-WH' => ['monthly' => 10000, 'yearly' => 100000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-CASHIER' => ['monthly' => 5000, 'yearly' => 50000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-STAFF' => ['monthly' => 3000, 'yearly' => 30000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-PRODUCT' => ['monthly' => 5000, 'yearly' => 50000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-STORAGE' => ['monthly' => 5000, 'yearly' => 50000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-TRANSACTION' => ['monthly' => 10000, 'yearly' => 100000, 'active' => true, 'sellable' => true, 'impl' => 'ready'],
                'CAP-API' => ['monthly' => 0, 'yearly' => 0, 'active' => false, 'sellable' => false, 'impl' => 'planned'],
            ];

            foreach ($addonPricing as $code => $cfg) {
                $existing = DB::table('addon_products')->where('addon_code', $code)->first();
                if (!$existing) {
                    continue;
                }

                $update = [
                    'price_monthly' => $cfg['monthly'],
                    'price_yearly' => $cfg['yearly'],
                    'is_sellable' => $cfg['sellable'],
                    'updated_at' => $now,
                ];

                if ($cfg['active'] !== null) {
                    $update['is_active'] = $cfg['active'];
                }

                if ($cfg['impl'] !== null) {
                    $meta = is_string($existing->metadata ?? null)
                        ? (json_decode($existing->metadata, true) ?: [])
                        : [];
                    $meta['implementation_status'] = $cfg['impl'];
                    $update['metadata'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
                }

                DB::table('addon_products')
                    ->where('id', $existing->id)
                    ->update($update);
            }
        }
    }

    public function down(): void
    {
        // Sinkronisasi harga komersial bersifat non-destruktif; tidak di-rollback agar tidak merusak data berjalan.
    }
};
