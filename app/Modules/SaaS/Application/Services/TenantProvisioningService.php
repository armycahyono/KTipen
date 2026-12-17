<?php

namespace App\Modules\SaaS\Application\Services;

use App\Core\Support\PhoneNumber;
use App\Models\User;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\Tenant;
use App\Modules\SaaS\Domain\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Layanan Registrasi & Provisioning Tenant Lintas Database (Platform + Operational).
 *
 * Prinsip Keamanan Lintas Database:
 * - Tidak mengasumsikan atomicity transaksi tunggal antara `ktipen_platform` dan `ktipen_operational`.
 * - Menggunakan status eksplisit pada `tenants`: `provisioning` -> `active` / `provisioning_failed`.
 * - Mendukung idempotency dan retry aman tanpa membuat duplikasi tenant.
 * - Kompensasi otomatis: bila tahap operasional gagal, transaksi operational di-rollback,
 *   tenant di platform ditandai `provisioning_failed`, audit log dicatat, dan token TIDAK diterbitkan.
 */
class TenantProvisioningService
{
    /**
     * @param array<string, mixed> $payload
     * @param callable|null $operationalStepHook Hook opsional (untuk pengujian simulasi kegagalan tahap operasional)
     * @return array<string, mixed>
     */
    public function registerAndProvision(array $payload, ?callable $operationalStepHook = null): array
    {
        $ownerName = trim((string) $payload['owner_name']);
        $storeName = trim((string) $payload['store_name']);
        $email = strtolower(trim((string) $payload['email']));
        $phone = !empty($payload['phone']) ? PhoneNumber::normalize((string) $payload['phone']) : null;
        $password = (string) $payload['password'];
        $planCode = strtoupper(trim((string) ($payload['plan_code'] ?? 'FREE')));
        $experienceService = app(ExperienceConfigurationService::class);
        $businessType = $experienceService->normalizeBusinessType((string) ($payload['business_type'] ?? 'retail'));
        $rawMode = strtolower(trim((string) ($payload['experience_mode'] ?? 'simple')));
        $experienceMode = in_array($rawMode, ExperienceConfigurationService::VALID_MODES, true) ? $rawMode : 'simple';
        $startTrial = !empty($payload['start_trial']);
        $idempotencyKey = !empty($payload['idempotency_key']) ? trim((string) $payload['idempotency_key']) : null;

        // 1. Cek apakah sudah ada tenant aktif / gagal provisioning untuk email atau idempotency_key ini
        $existingTenant = $this->findExistingTenant($email, $idempotencyKey);

        if ($existingTenant && $existingTenant->status === 'active') {
            // Jika idempotency_key sama persis dan tenant sudah aktif, kembalikan konteks tanpa duplikasi
            if ($idempotencyKey !== null && ($existingTenant->settings['provisioning_key'] ?? null) === $idempotencyKey) {
                return $this->loadCompletedProvisioningResult($existingTenant);
            }

            throw ValidationException::withMessages([
                'email' => ['Email ini sudah terdaftar pada usaha aktif di KTipen. Silakan login.'],
            ]);
        }

        // Cek duplikasi user operasional jika bukan skenario retry tenant yang gagal provisioning
        if (!$existingTenant) {
            $existingUser = User::on('operational')
                ->where('email', $email)
                ->whereNull('deleted_at')
                ->first();

            if ($existingUser) {
                throw ValidationException::withMessages([
                    'email' => ['Email sudah digunakan oleh akun lain. Silakan login atau gunakan email berbeda.'],
                ]);
            }
        }

        // 2. TAHAP A (Platform DB): Buat atau lanjutkan record Tenant berstatus `provisioning` + Subscription awal
        $platformDb = DB::connection('platform');
        [$tenant, $subscription] = $platformDb->transaction(function () use (
            $existingTenant,
            $ownerName,
            $storeName,
            $email,
            $phone,
            $planCode,
            $startTrial,
            $idempotencyKey
        ) {
            if ($existingTenant) {
                $settings = is_array($existingTenant->settings) ? $existingTenant->settings : [];
                $settings['retry_count'] = ((int) ($settings['retry_count'] ?? 0)) + 1;
                $settings['last_retry_at'] = now()->toIso8601String();
                if ($idempotencyKey) {
                    $settings['provisioning_key'] = $idempotencyKey;
                }

                $existingTenant->update([
                    'name' => $storeName,
                    'owner_name' => $ownerName,
                    'owner_phone' => $phone,
                    'status' => 'provisioning',
                    'settings' => $settings,
                ]);
                $tenant = $existingTenant->fresh();
            } else {
                $slug = $this->generateUniqueSlug($storeName);
                $tenantCode = 'KTP-' . strtoupper(Str::random(6));
                while (Tenant::on('platform')->where('tenant_code', $tenantCode)->exists()) {
                    $tenantCode = 'KTP-' . strtoupper(Str::random(6));
                }

                $tenant = Tenant::on('platform')->create([
                    'tenant_code' => $tenantCode,
                    'name' => $storeName,
                    'slug' => $slug,
                    'owner_name' => $ownerName,
                    'owner_email' => $email,
                    'owner_phone' => $phone,
                    'timezone' => 'Asia/Jakarta',
                    'currency' => 'IDR',
                    'status' => 'provisioning',
                    'settings' => array_filter([
                        'provisioning_key' => $idempotencyKey,
                        'provisioning_started_at' => now()->toIso8601String(),
                    ]),
                ]);
            }

            $subscription = TenantSubscription::on('platform')
                ->where('tenant_id', $tenant->id)
                ->latest('id')
                ->first();

            if (!$subscription) {
                $plan = $this->resolveInitialPlan($planCode, $startTrial);
                $isTrial = $startTrial && $plan && strtoupper((string) $plan->code) === 'BUSINESS';
                $trialDays = (int) (DB::connection('platform')->table('platform_settings')
                    ->where('setting_key', 'trial_days')
                    ->value('setting_value') ?? 30);

                $subscription = TenantSubscription::on('platform')->create([
                    'tenant_id' => $tenant->id,
                    'subscription_plan_id' => $plan->id,
                    'billing_cycle' => $isTrial ? 'trial' : 'free',
                    'status' => $isTrial ? 'trial' : 'active',
                    'starts_at' => now(),
                    'ends_at' => $isTrial ? now()->addDays(max(1, $trialDays)) : null,
                    'trial_ends_at' => $isTrial ? now()->addDays(max(1, $trialDays)) : null,
                    'grace_days' => TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS,
                ]);
            }

            return [$tenant, $subscription];
        });

        // 3. TAHAP B (Operational DB): Transaksi atomik internal operational (User, TenantUser, Branch, Warehouse, Access)
        try {
            $opResult = DB::connection('operational')->transaction(function () use (
                $tenant,
                $ownerName,
                $email,
                $phone,
                $password,
                $businessType,
                $experienceMode,
                $operationalStepHook
            ) {
                $opDb = DB::connection('operational');
                $now = now();

                if ($operationalStepHook) {
                    $operationalStepHook('before_user', $tenant);
                }

                // 3.1 Buat / ambil user operasional
                $user = User::on('operational')->where('email', $email)->first();
                if (!$user) {
                    $user = User::on('operational')->create([
                        'name' => $ownerName,
                        'email' => $email,
                        'phone' => $phone,
                        'password' => Hash::make($password),
                        'role' => 'owner',
                        'status' => 'active',
                    ]);
                }

                if ($operationalStepHook) {
                    $operationalStepHook('after_user', $tenant, $user);
                }

                // 3.2 Keanggotaan tenant_users
                $opDb->table('tenant_users')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'user_id' => $user->id],
                    [
                        'role' => 'owner',
                        'membership_status' => 'active',
                        'joined_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                // 3.3 Cabang utama
                if ($operationalStepHook) {
                    $operationalStepHook('before_branch', $tenant, $user);
                }

                $branch = $opDb->table('branches')
                    ->where('tenant_id', $tenant->id)
                    ->where('code', 'BR-01')
                    ->first();

                if (!$branch) {
                    $branchId = $opDb->table('branches')->insertGetId([
                        'tenant_id' => $tenant->id,
                        'code' => 'BR-01',
                        'name' => 'Cabang Utama',
                        'status' => 'active',
                        'is_default' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $branch = $opDb->table('branches')->where('id', $branchId)->first();
                }

                // 3.4 Gudang utama
                $warehouse = $opDb->table('warehouses')
                    ->where('tenant_id', $tenant->id)
                    ->where('code', 'WH-01')
                    ->first();

                if (!$warehouse) {
                    $warehouseId = $opDb->table('warehouses')->insertGetId([
                        'tenant_id' => $tenant->id,
                        'code' => 'WH-01',
                        'name' => 'Gudang Utama',
                        'type' => 'central',
                        'status' => 'active',
                        'is_default' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $warehouse = $opDb->table('warehouses')->where('id', $warehouseId)->first();
                }

                // 3.5 Hubungkan branch_warehouse (shared warehouse pivot)
                $opDb->table('branch_warehouse')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id],
                    [
                        'is_default' => true,
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                // 3.6 Akses cabang & gudang awal untuk owner
                $opDb->table('user_branch_access')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'branch_id' => $branch->id],
                    ['created_at' => $now, 'updated_at' => $now]
                );
                $opDb->table('user_warehouse_access')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'warehouse_id' => $warehouse->id],
                    ['created_at' => $now, 'updated_at' => $now]
                );

                // 3.7 Role owner
                $ownerRoleId = $opDb->table('roles')
                    ->whereNull('tenant_id')
                    ->where('name', 'owner')
                    ->value('id');
                if ($ownerRoleId) {
                    $existsRole = $opDb->table('user_role_assignments')
                        ->where('tenant_id', $tenant->id)
                        ->where('user_id', $user->id)
                        ->where('role_id', $ownerRoleId)
                        ->exists();
                    if (!$existsRole) {
                        $opDb->table('user_role_assignments')->insert([
                            'tenant_id' => $tenant->id,
                            'user_id' => $user->id,
                            'role_id' => $ownerRoleId,
                            'branch_id' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                // 3.8 Master awal minimal: metode pembayaran, satuan, kategori pengeluaran
                $this->seedOperationalTenantDefaults($opDb, (int) $tenant->id, $now);

                // 3.9 Simpan Business Category, Experience Mode, & Operational Settings awal yang aman
                $experienceService = app(ExperienceConfigurationService::class);
                $experienceService->updateTenantMode((int) $tenant->id, $experienceMode, (int) $user->id);
                $experienceService->updateTenantBusinessType((int) $tenant->id, $businessType, (int) $user->id);

                $opDb->table('tenant_settings')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'setting_key' => 'store_pos_settings'],
                    [
                        'setting_value' => json_encode([
                            'enable_table_management' => false,
                            'enable_dine_in_takeaway' => false,
                            'enable_kitchen_orders' => false,
                            'enable_multi_unit' => false,
                            'recipient_mode' => 'optional',
                            'allow_negative_stock' => false,
                            'enable_fnb_mode' => false,
                        ], JSON_UNESCAPED_UNICODE),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                $opDb->table('tenant_settings')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'setting_key' => 'store_tax_settings'],
                    [
                        'setting_value' => json_encode([
                            'tax_enabled' => false,
                            'tax_name' => 'PPN',
                            'tax_rate' => 0,
                            'tax_inclusive' => false,
                            'rounding_mode' => 0,
                            'rounding_label' => 'Pembulatan Kasir',
                            'rounding_direction' => 'nearest',
                        ], JSON_UNESCAPED_UNICODE),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                return [
                    'user' => $user,
                    'branch' => $branch,
                    'warehouse' => $warehouse,
                ];
            });
        } catch (Throwable $e) {
            // KOMPENSASI: tandai tenant sebagai provisioning_failed & catat log audit platform (tanpa menerbitkan token!)
            $settings = is_array($tenant->settings) ? $tenant->settings : [];
            $settings['last_provisioning_error'] = $e->getMessage();
            $settings['provisioning_failed_at'] = now()->toIso8601String();

            $tenant->update([
                'status' => 'provisioning_failed',
                'settings' => $settings,
            ]);

            DB::connection('platform')->table('platform_audit_logs')->insert([
                'platform_user_id' => null,
                'tenant_id' => $tenant->id,
                'module' => 'provisioning',
                'action' => 'TENANT_PROVISIONING_FAILED',
                'severity' => 'critical',
                'subject_type' => 'Tenant',
                'subject_id' => $tenant->id,
                'description' => 'Inisialisasi database operasional gagal: ' . $e->getMessage(),
                'new_values' => json_encode(['status' => 'provisioning_failed', 'email' => $email]),
                'created_at' => now(),
            ]);

            Log::error('KTipen tenant provisioning failed', [
                'tenant_id' => $tenant->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        // 4. TAHAP C (Platform DB): Finalisasi status tenant -> `active` + owner_user_id
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        unset($settings['last_provisioning_error'], $settings['provisioning_failed_at']);
        $settings['provisioned_at'] = now()->toIso8601String();

        $tenant->update([
            'owner_user_id' => $opResult['user']->id,
            'status' => 'active',
            'settings' => $settings,
        ]);

        return [
            'tenant' => $tenant->fresh(['latestSubscription.plan']),
            'subscription' => $subscription->fresh('plan'),
            'user' => $opResult['user'],
            'branch' => $opResult['branch'],
            'warehouse' => $opResult['warehouse'],
        ];
    }

    private function findExistingTenant(string $email, ?string $idempotencyKey): ?Tenant
    {
        if ($idempotencyKey !== null) {
            $byKey = Tenant::on('platform')
                ->whereNull('deleted_at')
                ->where('settings->provisioning_key', $idempotencyKey)
                ->first();
            if ($byKey) {
                return $byKey;
            }
        }

        return Tenant::on('platform')
            ->whereNull('deleted_at')
            ->where('owner_email', $email)
            ->orderByDesc('id')
            ->first();
    }

    private function loadCompletedProvisioningResult(Tenant $tenant): array
    {
        $opDb = DB::connection('operational');
        $user = User::on('operational')->findOrFail((int) $tenant->owner_user_id);
        $branch = $opDb->table('branches')->where('tenant_id', $tenant->id)->orderByDesc('is_default')->first();
        $warehouse = $opDb->table('warehouses')->where('tenant_id', $tenant->id)->orderByDesc('is_default')->first();
        $subscription = TenantSubscription::on('platform')->with('plan')->where('tenant_id', $tenant->id)->latest('id')->first();

        return [
            'tenant' => $tenant->fresh(['latestSubscription.plan']),
            'subscription' => $subscription,
            'user' => $user,
            'branch' => $branch,
            'warehouse' => $warehouse,
        ];
    }

    private function resolveInitialPlan(string $planCode, bool $startTrial): SubscriptionPlan
    {
        $targetCode = $startTrial ? 'BUSINESS' : $planCode;
        $plan = SubscriptionPlan::on('platform')
            ->where('code', $targetCode)
            ->where('is_active', true)
            ->first();

        if ($plan) {
            return $plan;
        }

        return SubscriptionPlan::on('platform')
            ->where('code', 'FREE')
            ->firstOr(function () {
                return SubscriptionPlan::on('platform')->create([
                    'code' => 'FREE',
                    'name' => 'FREE',
                    'description' => 'Paket dasar permanen KTipen.',
                    'price_monthly' => null,
                    'price_yearly' => null,
                    'limits' => null,
                    'is_active' => true,
                    'sort_order' => 1,
                ]);
            });
    }

    private function generateUniqueSlug(string $storeName): string
    {
        $base = Str::slug($storeName) ?: 'usaha';
        $slug = $base;
        $counter = 1;
        while (Tenant::on('platform')->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function seedOperationalTenantDefaults($opDb, int $tenantId, $now): void
    {
        $methods = [
            ['code' => 'CASH', 'name' => 'Tunai', 'type' => 'cash', 'is_cash' => true, 'sort_order' => 1],
            ['code' => 'TRANSFER', 'name' => 'Transfer Manual', 'type' => 'bank_transfer', 'is_cash' => false, 'sort_order' => 2],
        ];
        foreach ($methods as $m) {
            $opDb->table('payment_methods')->updateOrInsert(
                ['tenant_id' => $tenantId, 'code' => $m['code']],
                array_merge($m, ['tenant_id' => $tenantId, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
        }

        $units = [
            ['symbol' => 'PCS', 'name' => 'Pieces', 'category' => 'quantity'],
            ['symbol' => 'BTL', 'name' => 'Botol', 'category' => 'quantity'],
            ['symbol' => 'BKS', 'name' => 'Bungkus', 'category' => 'quantity'],
            ['symbol' => 'KG', 'name' => 'Kilogram', 'category' => 'weight'],
            ['symbol' => 'BOX', 'name' => 'Dus / Box', 'category' => 'quantity'],
        ];
        foreach ($units as $u) {
            $opDb->table('units')->updateOrInsert(
                ['tenant_id' => $tenantId, 'symbol' => $u['symbol']],
                array_merge($u, ['tenant_id' => $tenantId, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
        }

        $opDb->table('expense_categories')->updateOrInsert(
            ['tenant_id' => $tenantId, 'code' => 'OPR'],
            [
                'tenant_id' => $tenantId,
                'code' => 'OPR',
                'name' => 'Operasional Harian',
                'description' => 'Pengeluaran operasional rutin toko',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }
}
