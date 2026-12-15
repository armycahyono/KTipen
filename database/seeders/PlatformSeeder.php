<?php

namespace Database\Seeders;

use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection('platform');
        $now = now();

        // 1. Paket langganan awal (FREE permanen, PRO, BUSINESS) tanpa hardcode harga/kapasitas final
        $plans = [
            [
                'code' => 'FREE',
                'name' => 'FREE',
                'description' => 'Paket dasar permanen untuk operasional POS UMKM. Batas kapasitas dikonfigurasi melalui Platform Console.',
                'price_monthly' => null,
                'price_yearly' => null,
                'limits' => null,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'PRO',
                'name' => 'PRO',
                'description' => 'Paket berkembang untuk usaha multi-kasir dan multi-cabang. Harga & kapasitas dikonfigurasi melalui Platform Console.',
                'price_monthly' => null,
                'price_yearly' => null,
                'limits' => null,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'BUSINESS',
                'name' => 'BUSINESS',
                'description' => 'Paket lengkap multi-cabang & multi-gudang (juga menjadi acuan fasilitas TRIAL 30 hari).',
                'price_monthly' => null,
                'price_yearly' => null,
                'limits' => null,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            $db->table('subscription_plans')->updateOrInsert(
                ['code' => $plan['code']],
                array_merge($plan, ['updated_at' => $now, 'created_at' => $now])
            );
        }

        // 2. Pengaturan awal Platform
        $settings = [
            ['setting_key' => 'app_name', 'setting_value' => 'KTipen', 'value_type' => 'string'],
            ['setting_key' => 'trial_days', 'setting_value' => '30', 'value_type' => 'integer'],
            ['setting_key' => 'trial_plan_code', 'setting_value' => 'BUSINESS', 'value_type' => 'string'],
            ['setting_key' => 'default_currency', 'setting_value' => 'IDR', 'value_type' => 'string'],
            ['setting_key' => 'default_timezone', 'setting_value' => 'Asia/Jakarta', 'value_type' => 'string'],
        ];

        foreach ($settings as $setting) {
            $db->table('platform_settings')->updateOrInsert(
                ['setting_key' => $setting['setting_key']],
                array_merge($setting, ['updated_at' => $now, 'created_at' => $now])
            );
        }

        // 3. Bootstrap administrator platform hanya bila kredensial disediakan via environment (tanpa password hardcoded)
        $adminEmail = env('PLATFORM_ADMIN_EMAIL');
        $adminPassword = env('PLATFORM_ADMIN_PASSWORD');
        if (is_string($adminEmail) && trim($adminEmail) !== '' && is_string($adminPassword) && strlen($adminPassword) >= 12) {
            PlatformUser::on('platform')->firstOrCreate(
                ['email' => strtolower(trim($adminEmail))],
                [
                    'name' => env('PLATFORM_ADMIN_NAME', 'KTipen Platform Admin'),
                    'password' => Hash::make($adminPassword),
                    'role' => 'super_admin',
                    'is_active' => true,
                    'email_verified_at' => $now,
                ]
            );
        }
    }
}
