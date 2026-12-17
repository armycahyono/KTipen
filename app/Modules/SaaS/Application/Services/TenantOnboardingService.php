<?php

namespace App\Modules\SaaS\Application\Services;

use App\Core\Support\PhoneNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TenantOnboardingService
{
    public function __construct(
        protected ExperienceConfigurationService $experienceService
    ) {}

    /**
     * Daftarkan organisasi/toko baru beserta Owner, cabang utama, gudang,
     * paket langganan, dan data master awal agar toko langsung siap bertransaksi.
     */
    public function registerTenant(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $ownerName = trim((string) $data['owner_name']);
            $email = strtolower(trim((string) $data['email']));
            $rawPhone = isset($data['phone']) ? trim((string) $data['phone']) : '';
            $normalizedPhone = $rawPhone !== '' ? (PhoneNumber::normalizeE164($rawPhone) ?? $rawPhone) : null;
            $storeName = trim((string) $data['store_name']);
            $businessType = $this->experienceService->normalizeBusinessType((string) ($data['business_type'] ?? 'retail'));
            $city = trim((string) ($data['city'] ?? ''));
            $rawExperienceMode = isset($data['experience_mode']) ? strtolower(trim((string) $data['experience_mode'])) : '';
            $experienceMode = $rawExperienceMode !== '' ? $rawExperienceMode : 'simple';
            $planCode = strtoupper((string) ($data['plan_code'] ?? 'trial'));

            // 1. Buat akun Pemilik Toko (Owner)
            $owner = User::create([
                'name' => $ownerName,
                'email' => $email,
                'phone' => $normalizedPhone,
                'role' => 'owner',
                'status' => 'active',
                'password' => Hash::make((string) $data['password']),
                'email_verified_at' => now(),
            ]);

            // 2. Buat slug & business_code unik untuk toko (hindari subdomain terlarang)
            $reservedSlugs = config('app.reserved_subdomains', ['www', 'api', 'app', 'console', 'toko']);
            $baseSlug = Str::slug($storeName) ?: 'toko';
            $slug = in_array($baseSlug, $reservedSlugs, true) ? $baseSlug . '-store' : $baseSlug;
            while (
                in_array($slug, $reservedSlugs, true) ||
                DB::table('tenants')->where('slug', $slug)->exists()
            ) {
                $slug = $baseSlug . '-' . strtolower(Str::random(4));
            }

            do {
                $businessCode = 'SLM-' . strtoupper(Str::random(6));
            } while (DB::table('tenants')->where('business_code', $businessCode)->exists());

            $tenantId = DB::table('tenants')->insertGetId([
                'name' => $storeName,
                'slug' => $slug,
                'business_code' => $businessCode,
                'owner_user_id' => $owner->id,
                'email' => $email,
                'phone' => $normalizedPhone ?? '-',
                'address' => $city !== '' ? $city : null,
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. Cabang Utama & Gudang Utama
            $branchName = $city !== '' ? "Cabang Utama {$city}" : 'Cabang Utama';
            $branchId = DB::table('branches')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_code' => 'BR-001',
                'name' => $branchName,
                'branch_type' => 'store',
                'phone' => $normalizedPhone,
                'email' => $email,
                'address' => $city !== '' ? $city : null,
                'timezone' => 'Asia/Jakarta',
                'is_main_branch' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $warehouseId = DB::table('warehouses')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_code' => 'WH-001',
                'name' => 'Gudang Toko Utama',
                'warehouse_type' => 'sales',
                'address' => $city !== '' ? $city : null,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('branch_warehouse')) {
                DB::table('branch_warehouse')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'warehouse_id' => $warehouseId,
                    'is_default' => true,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (Schema::hasTable('user_warehouse_access')) {
                DB::table('user_warehouse_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $owner->id,
                    'warehouse_id' => $warehouseId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 4. Keanggotaan Tenant, Akses Cabang & Role Standar
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'branch_id' => $branchId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $rolesToSeed = [
                ['name' => 'owner', 'description' => 'Pemilik Utama Toko'],
                ['name' => 'admin', 'description' => 'Administrator Tenant'],
                ['name' => 'supervisor', 'description' => 'Supervisor / Kepala Cabang'],
                ['name' => 'cashier', 'description' => 'Kasir Operasional POS'],
            ];
            $ownerRoleId = null;
            foreach ($rolesToSeed as $roleRow) {
                $rid = DB::table('roles')->insertGetId([
                    'tenant_id' => $tenantId,
                    'name' => $roleRow['name'],
                    'description' => $roleRow['description'],
                    'is_system' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($roleRow['name'] === 'owner') {
                    $ownerRoleId = $rid;
                }
            }

            if ($ownerRoleId !== null) {
                DB::table('user_role_assignments')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $owner->id,
                    'role_id' => $ownerRoleId,
                    'branch_id' => $branchId,
                    'assigned_by' => $owner->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 5. Paket Langganan (wajib tersedia, aktif, dan valid di subscription_plans)
            $requestedPlanCode = strtoupper(trim((string) $planCode));
            if ($requestedPlanCode === '') {
                $requestedPlanCode = 'TRIAL';
            }

            $plan = DB::table('subscription_plans')->where('code', $requestedPlanCode)->first();
            $isAvailableForNew = $plan && property_exists($plan, 'is_available_for_new')
                ? (bool) $plan->is_available_for_new
                : (bool) $plan;

            if (!$plan || !(bool) $plan->is_active || !$isAvailableForNew) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'plan_code' => ["Paket {$requestedPlanCode} tidak tersedia untuk pendaftaran baru."],
                ]);
            }

            $isTrial = $requestedPlanCode === 'TRIAL';
            $isFree = $requestedPlanCode === 'FREE';
            $isPaidRequested = !$isTrial && !$isFree && (float) ($plan->price_monthly ?? 0) > 0;
            $effectivePlan = $plan;

            // Self-onboarding publik tidak boleh langsung mengaktifkan paket berbayar gratis:
            // aktifkan TRIAL (atau FREE bila TRIAL tidak tersedia) dan terbitkan invoice unpaid untuk paket berbayar.
            if ($isPaidRequested) {
                $fallbackPlan = DB::table('subscription_plans')->where('code', 'TRIAL')->where('is_active', true)->first()
                    ?: DB::table('subscription_plans')->where('code', 'FREE')->where('is_active', true)->first();
                if ($fallbackPlan) {
                    $effectivePlan = $fallbackPlan;
                    $isTrial = strtoupper((string) $fallbackPlan->code) === 'TRIAL';
                    $isFree = strtoupper((string) $fallbackPlan->code) === 'FREE';
                }
            }

            $subStart = now();
            $subEnd = null;

            if ($isTrial) {
                $rawTrialDays = DB::table('plan_entitlements')
                    ->where('subscription_plan_id', $effectivePlan->id)
                    ->where('entitlement_key', 'trial_days')
                    ->value('entitlement_value');

                $trialDays = is_numeric($rawTrialDays) ? (int) $rawTrialDays : 0;
                if ($trialDays <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'plan_code' => ['Konfigurasi durasi paket TRIAL belum valid (trial_days harus > 0).'],
                    ]);
                }
                $subEnd = now()->addDays($trialDays);
            }

            $subscriptionId = DB::table('tenant_subscriptions')->insertGetId([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $effectivePlan->id,
                'start_date' => $subStart,
                'end_date' => $subEnd,
                'billing_cycle' => 'monthly',
                'status' => $isTrial ? 'trial' : 'active',
                'auto_renew' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($isPaidRequested) {
                app(\App\Modules\Platform\Application\Services\SubscriptionBillingService::class)
                    ->createSubscriptionInvoice(
                        tenantId: $tenantId,
                        planId: (int) $plan->id,
                        months: 1,
                        paymentMode: 'manual_transfer'
                    );
            }

            // 6. Data Master Awal (Satuan, Harga, Guest, Laci Kasir, Metode Bayar, Pajak, COA, Loyalty, Kanal)
            $defaultUnits = [
                ['symbol' => 'PCS', 'name' => 'Pieces', 'category' => 'quantity'],
                ['symbol' => 'BTL', 'name' => 'Botol', 'category' => 'quantity'],
                ['symbol' => 'BKS', 'name' => 'Bungkus', 'category' => 'quantity'],
                ['symbol' => 'DUS', 'name' => 'Dus', 'category' => 'quantity'],
                ['symbol' => 'KG', 'name' => 'Kilogram', 'category' => 'weight'],
            ];
            foreach ($defaultUnits as $u) {
                DB::table('units')->insert([
                    'tenant_id' => $tenantId,
                    'unit_symbol' => $u['symbol'],
                    'unit_name' => $u['name'],
                    'unit_category' => $u['category'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('price_lists')->insert([
                'tenant_id' => $tenantId,
                'code' => 'PL-RETAIL',
                'name' => 'Harga Retail Toko',
                'currency' => 'IDR',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('customers')->insert([
                'tenant_id' => $tenantId,
                'customer_code' => 'CUST-GUEST',
                'customer_type' => 'individual',
                'name' => 'Pelanggan Umum',
                'display_name' => 'Guest',
                'is_general_guest' => true,
                'is_active' => true,
                'verification_status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('cash_registers')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'code' => 'REG-01',
                'name' => 'Laci Kasir Utama 01',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $paymentMethods = [
                ['code' => 'CASH', 'name' => 'Tunai (Cash)', 'type' => 'cash', 'is_cash' => true, 'sort_order' => 1],
                ['code' => 'TRANSFER', 'name' => 'Transfer Bank', 'type' => 'bank_transfer', 'is_cash' => false, 'sort_order' => 2],
                ['code' => 'QRIS', 'name' => 'QRIS', 'type' => 'qr', 'is_cash' => false, 'sort_order' => 3],
                ['code' => 'TEMPO', 'name' => 'Tempo / Kredit B2B', 'type' => 'credit_tempo', 'is_cash' => false, 'sort_order' => 4],
            ];
            foreach ($paymentMethods as $pm) {
                DB::table('payment_methods')->insert([
                    'tenant_id' => $tenantId,
                    'code' => $pm['code'],
                    'name' => $pm['name'],
                    'type' => $pm['type'],
                    'is_cash' => $pm['is_cash'],
                    'sort_order' => $pm['sort_order'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $taxCatId = DB::table('tax_categories')->insertGetId([
                'tenant_id' => $tenantId,
                'code' => 'PPN',
                'name' => 'Pajak Pertambahan Nilai',
                'description' => 'Konfigurasi pajak penjualan (nonaktif secara bawaan, dapat diatur di Pengaturan Toko)',
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $taxRateId = DB::table('tax_rates')->insertGetId([
                'tenant_id' => $tenantId,
                'tax_category_id' => $taxCatId,
                'name' => 'Pajak Penjualan',
                'rate' => 0.0000,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tax_rules')->insert([
                'tenant_id' => $tenantId,
                'tax_rate_id' => $taxRateId,
                'name' => 'Aturan Pajak Penjualan',
                'scope' => 'sales',
                'is_inclusive' => false,
                'priority' => 1,
                'is_compound' => false,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_settings')->insert([
                'tenant_id' => $tenantId,
                'setting_key' => 'store_tax_settings',
                'setting_value' => json_encode([
                    'tax_enabled' => false,
                    'tax_name' => 'PPN',
                    'tax_rate' => 0,
                    'tax_inclusive' => false,
                    'rounding_mode' => 0,
                    'rounding_label' => 'Pembulatan Kasir',
                    'rounding_direction' => 'nearest',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('calculation_rounding_rules')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'currency_code' => 'IDR',
                'rounding_method' => 'nearest',
                'rounding_unit' => 100.0000,
                'apply_to_cash_only' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Pengaturan operasional awal yang aman dan mandiri (tidak otomatis mengaktifkan meja/dine-in/dapur)
            DB::table('tenant_settings')->insert([
                [
                    'tenant_id' => $tenantId,
                    'setting_key' => 'store_operational_settings',
                    'setting_value' => json_encode([
                        'business_type' => $businessType,
                        'city' => $city,
                        'slogan' => '',
                        'receipt_footer' => 'Terima kasih atas kunjungan Anda!',
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'setting_key' => 'store_pos_settings',
                    'setting_value' => json_encode([
                        'enable_table_management' => false,
                        'enable_dine_in_takeaway' => false,
                        'enable_kitchen_orders' => false,
                        'enable_multi_unit' => false,
                        'recipient_mode' => 'optional',
                        'allow_negative_stock' => false,
                        'enable_fnb_mode' => false,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            // Simpan Experience Mode & Jenis Usaha awal dalam transaksi database yang sama
            $this->experienceService->updateTenantMode($tenantId, $experienceMode, $owner->id);
            $this->experienceService->updateTenantBusinessType($tenantId, $businessType, $owner->id);

            // Kanal POS & Webstore + Program Loyalty + COA SAK EMKM
            DB::table('sales_channels')->insert([
                [
                    'tenant_id' => $tenantId,
                    'code' => 'POS-STORE',
                    'name' => 'Kanal Kasir Toko Fisik',
                    'channel_type' => 'pos',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'code' => 'WEBSTORE',
                    'name' => 'Webstore SalamPOS',
                    'channel_type' => 'webstore',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            $tenant = DB::table('tenants')->where('id', $tenantId)->first();
            $branch = DB::table('branches')->where('id', $branchId)->first();
            $subscription = DB::table('tenant_subscriptions')->where('id', $subscriptionId)->first();

            return [
                'user' => $owner,
                'tenant' => $tenant,
                'branch' => $branch,
                'plan' => $plan,
                'subscription' => $subscription,
                'business_type' => $businessType,
                'experience_mode' => $experienceMode,
            ];
        });
    }
}
