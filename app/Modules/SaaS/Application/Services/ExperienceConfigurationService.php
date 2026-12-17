<?php

namespace App\Modules\SaaS\Application\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ExperienceConfigurationService
{
    public const VALID_MODES = ['simple', 'business', 'professional'];
    public const VALID_BUSINESS_TYPES = ['retail', 'fnb', 'fashion', 'services'];

    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {
    }

    /**
     * Ambil mode pengalaman aktif tenant dari tenant_settings.
     * Tenant lama tanpa konfigurasi mendapatkan fallback default ('business').
     */
    public function getTenantMode(int $tenantId): string
    {
        $settingKey = (string) config('experience.setting_key', 'experience_settings');
        $defaultMode = (string) config('experience.default_mode', 'business');

        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->first();

        if (!$row || empty($row->setting_value)) {
            return in_array($defaultMode, self::VALID_MODES, true) ? $defaultMode : 'business';
        }

        $decoded = json_decode((string) $row->setting_value, true);
        $mode = is_array($decoded) ? strtolower(trim((string) ($decoded['experience_mode'] ?? ''))) : '';

        if (!in_array($mode, self::VALID_MODES, true)) {
            return in_array($defaultMode, self::VALID_MODES, true) ? $defaultMode : 'business';
        }

        return $mode;
    }

    /**
     * Ambil metadata mentah pengaturan experience tenant (untuk audit & tampilan).
     */
    public function getTenantSettingMeta(int $tenantId): array
    {
        $settingKey = (string) config('experience.setting_key', 'experience_settings');
        $defaultMode = (string) config('experience.default_mode', 'business');

        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->first();

        $decoded = $row && !empty($row->setting_value)
            ? json_decode((string) $row->setting_value, true)
            : null;

        $mode = is_array($decoded) ? strtolower(trim((string) ($decoded['experience_mode'] ?? ''))) : '';
        $isDefault = !in_array($mode, self::VALID_MODES, true);

        return [
            'experience_mode' => $isDefault ? $defaultMode : $mode,
            'business_type' => $this->normalizeBusinessType(is_array($decoded) ? ($decoded['business_type'] ?? null) : null),
            'is_default' => $isDefault,
            'version' => is_array($decoded) ? (int) ($decoded['version'] ?? config('experience.version', 1)) : (int) config('experience.version', 1),
            'updated_by' => is_array($decoded) ? ($decoded['updated_by'] ?? null) : null,
            'updated_at' => $row?->updated_at,
        ];
    }

    public function normalizeBusinessType(?string $raw): string
    {
        $val = strtolower(trim((string) $raw));
        if (in_array($val, self::VALID_BUSINESS_TYPES, true)) {
            return $val;
        }
        return match ($val) {
            'cafe', 'kafe', 'resto', 'restaurant', 'kuliner', 'food', 'beverage' => 'fnb',
            'baju', 'pakaian', 'distro', 'butik', 'cosmetic', 'kosmetik', 'apparel' => 'fashion',
            'service', 'jasa', 'laundry', 'salon', 'barber', 'barbershop', 'bengkel' => 'services',
            default => 'retail',
        };
    }

    public function getBusinessTypePreset(string $type): array
    {
        $normalized = $this->normalizeBusinessType($type);
        $presets = [
            'retail' => [
                'code' => 'retail',
                'name' => 'Toko Retail',
                'tagline' => 'Kelontong, sembako, minimarket, dan toko barang dagangan',
                'description' => 'Menggambarkan usaha penjualan barang fisik eceran maupun grosir. Tidak membatasi fitur produk, varian, multi-satuan, maupun layanan jasa.',
                'examples' => [
                    'Toko kelontong & sembako',
                    'Minimarket & swalayan',
                    'Toko elektronik & perlengkapan rumah',
                    'Alat tulis & bahan bangunan',
                ],
                'characteristics' => [
                    'Umumnya menjual barang stok dengan transaksi kasir cepat',
                    'Sering menggunakan pemindai barcode dan multi-satuan (Pcs/Dus)',
                    'Tetap bebas menggunakan varian, produk jasa, atau fitur operasional lain',
                ],
                'recommended_defaults' => [
                    'default_product_type' => 'goods',
                ],
            ],
            'fnb' => [
                'code' => 'fnb',
                'name' => 'Kuliner',
                'tagline' => 'Kedai kopi, gerai minuman, restoran, bakery, dan warung makan',
                'description' => 'Menggambarkan usaha makanan dan minuman. Tidak otomatis mengaktifkan meja, Dine-In, atau dapur; fitur tersebut dapat diaktifkan terpisah sesuai kebutuhan.',
                'examples' => [
                    'Kedai kopi & gerai minuman',
                    'Restoran & rumah makan',
                    'Bakery, kue & makanan ringan',
                    'Katering & warung makan',
                ],
                'characteristics' => [
                    'Dapat berjalan sebagai kasir cepat (counter/takeaway) maupun dengan manajemen meja',
                    'Mendukung varian rasa/ukuran serta catatan pesanan',
                    'Manajemen Meja, Dine-In/Takeaway, dan Dapur diatur mandiri di Pengaturan Toko',
                ],
                'recommended_defaults' => [
                    'default_product_type' => 'goods',
                ],
            ],
            'fashion' => [
                'code' => 'fashion',
                'name' => 'Fashion',
                'tagline' => 'Pakaian, sepatu, tas, aksesori, butik, dan distro',
                'description' => 'Menggambarkan usaha sandang dan aksesori dengan variasi ukuran, warna, atau model. Tidak membatasi penggunaan barcode, multi-satuan, atau jasa.',
                'examples' => [
                    'Pakaian & distro',
                    'Sepatu & tas',
                    'Aksesori & butik',
                ],
                'characteristics' => [
                    'Umumnya memiliki variasi ukuran, warna, atau tipe pada setiap produk',
                    'Mendukung barcode per varian dan pelacakan stok per SKU',
                    'Tetap bebas menggunakan multi-satuan, produk jasa, atau fitur operasional lain',
                ],
                'recommended_defaults' => [
                    'default_product_type' => 'goods',
                ],
            ],
            'services' => [
                'code' => 'services',
                'name' => 'Jasa',
                'tagline' => 'Laundry, salon, barbershop, bengkel, servis elektronik & layanan',
                'description' => 'Menggambarkan usaha berbasis layanan dan perawatan. Tetap mendukung penjualan barang fisik sekaligus produk jasa tanpa mengunci tipe produk.',
                'examples' => [
                    'Laundry & cuci kendaraan',
                    'Salon, barbershop & perawatan',
                    'Bengkel & servis elektronik',
                    'Jasa konsultasi & layanan harian',
                ],
                'characteristics' => [
                    'Umumnya menawarkan layanan tanpa pemotongan stok fisik wajib',
                    'Dapat dikombinasikan dengan penjualan barang fisik/produk pendamping',
                    'Rekomendasi awal tipe produk Jasa, namun tetap bebas membuat Barang',
                ],
                'recommended_defaults' => [
                    'default_product_type' => 'service',
                ],
            ],
        ];

        return $presets[$normalized];
    }

    /**
     * Ambil pengaturan operasional kasir mandiri milik tenant dari store_pos_settings.
     * Menjaga kompatibilitas tenant lama yang hanya menyimpan enable_fnb_mode.
     */
    public function getTenantOperationalSettings(int $tenantId): array
    {
        $row = DB::connection('operational')
            ->table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'store_pos_settings')
            ->first();

        $raw = ($row && !empty($row->setting_value))
            ? (json_decode((string) $row->setting_value, true) ?: [])
            : [];

        $hasTableSetting = array_key_exists('enable_table_management', $raw);
        $hasDineInSetting = array_key_exists('enable_dine_in_takeaway', $raw);
        $legacyFnb = (bool) ($raw['enable_fnb_mode'] ?? false);

        if (!$hasTableSetting && !$hasDineInSetting) {
            $enableTableManagement = $legacyFnb;
            $enableDineInTakeaway = $legacyFnb;
        } else {
            $enableTableManagement = $hasTableSetting ? (bool) $raw['enable_table_management'] : false;
            $enableDineInTakeaway = $hasDineInSetting ? (bool) $raw['enable_dine_in_takeaway'] : false;
        }
        $enableKitchenOrders = array_key_exists('enable_kitchen_orders', $raw)
            ? (bool) $raw['enable_kitchen_orders']
            : false;

        $recipientMode = in_array(($raw['recipient_mode'] ?? 'optional'), ['off', 'optional', 'required'], true)
            ? (string) ($raw['recipient_mode'] ?? 'optional')
            : 'optional';

        return [
            'enable_table_management' => $enableTableManagement,
            'enable_dine_in_takeaway' => $enableDineInTakeaway,
            'enable_kitchen_orders' => $enableKitchenOrders,
            'enable_multi_unit' => (bool) ($raw['enable_multi_unit'] ?? false),
            'recipient_mode' => $recipientMode,
            'allow_negative_stock' => (bool) ($raw['allow_negative_stock'] ?? false),
            'enable_fnb_mode' => $enableTableManagement || $enableDineInTakeaway,
        ];
    }

    public function getAllBusinessTypePresets(): array
    {
        return array_values(array_map(
            fn (string $code) => $this->getBusinessTypePreset($code),
            self::VALID_BUSINESS_TYPES
        ));
    }

    public function getTenantBusinessType(int $tenantId): string
    {
        $settingKey = (string) config('experience.setting_key', 'experience_settings');
        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->first();

        if ($row && !empty($row->setting_value)) {
            $decoded = json_decode((string) $row->setting_value, true);
            if (is_array($decoded) && !empty($decoded['business_type'])) {
                return $this->normalizeBusinessType((string) $decoded['business_type']);
            }
        }

        $storeProfile = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'store_profile')
            ->first();

        if ($storeProfile && !empty($storeProfile->setting_value)) {
            $decodedProfile = json_decode((string) $storeProfile->setting_value, true);
            if (is_array($decodedProfile) && !empty($decodedProfile['business_type'])) {
                return $this->normalizeBusinessType((string) $decodedProfile['business_type']);
            }
        }

        return 'retail';
    }

    public function updateTenantBusinessType(int $tenantId, string $businessType, ?int $updatedBy = null): array
    {
        $normalized = $this->normalizeBusinessType($businessType);
        $previous = $this->getTenantBusinessType($tenantId);
        $settingKey = (string) config('experience.setting_key', 'experience_settings');
        $now = now();

        $existing = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->first();

        $decoded = $existing && !empty($existing->setting_value)
            ? (json_decode((string) $existing->setting_value, true) ?: [])
            : [];

        $payload = array_merge($decoded, [
            'experience_mode' => $decoded['experience_mode'] ?? $this->getTenantMode($tenantId),
            'business_type' => $normalized,
            'version' => (int) config('experience.version', 1),
            'updated_by' => $updatedBy,
            'updated_at' => $now->toIso8601String(),
        ]);

        if ($existing) {
            DB::table('tenant_settings')
                ->where('id', $existing->id)
                ->update([
                    'setting_value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
        } else {
            DB::table('tenant_settings')->insert([
                'tenant_id' => $tenantId,
                'setting_key' => $settingKey,
                'setting_value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $storeProfileRow = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'store_profile')
            ->first();

        if ($storeProfileRow && !empty($storeProfileRow->setting_value)) {
            $profileData = json_decode((string) $storeProfileRow->setting_value, true);
            if (is_array($profileData)) {
                $profileData['business_type'] = $normalized;
                DB::table('tenant_settings')
                    ->where('id', $storeProfileRow->id)
                    ->update([
                        'setting_value' => json_encode($profileData, JSON_UNESCAPED_UNICODE),
                        'updated_at' => $now,
                    ]);
            }
        }

        return [
            'previous_business_type' => $previous,
            'business_type' => $normalized,
            'changed' => $previous !== $normalized,
        ];
    }

    public function getAllowedModesForPlan(?string $planCode, ?string $subscriptionStatus = null): array
    {
        $status = strtolower(trim((string) $subscriptionStatus));
        $code = strtoupper(trim((string) $planCode));

        if ($status === 'trial' || in_array($code, ['PRO', 'ENTERPRISE', 'TRIAL', 'UNLIMITED'], true)) {
            return ['simple', 'business', 'professional'];
        }

        if (in_array($code, ['BUSINESS', 'GROWTH'], true)) {
            return ['simple', 'business'];
        }

        return ['simple'];
    }

    public function isModeAllowedForTenant(int $tenantId, string $mode): bool
    {
        $normalized = strtolower(trim($mode));
        if (!in_array($normalized, self::VALID_MODES, true)) {
            return false;
        }

        $entitlements = $this->entitlementService->getEffectiveEntitlements($tenantId);
        $allowed = $this->getAllowedModesForPlan(
            $entitlements['plan_code'] ?? 'FREE',
            $entitlements['subscription_status'] ?? null
        );

        return in_array($normalized, $allowed, true);
    }

    /**
     * Simpan perubahan mode pengalaman tenant ke tenant_settings.
     * Tidak mengubah subscription, entitlement, maupun data bisnis.
     */
    public function updateTenantMode(int $tenantId, string $mode, ?int $updatedBy = null): array
    {
        $normalized = strtolower(trim($mode));
        if (!in_array($normalized, self::VALID_MODES, true)) {
            throw new InvalidArgumentException("Experience mode tidak valid: {$mode}");
        }

        $previousMode = $this->getTenantMode($tenantId);
        $settingKey = (string) config('experience.setting_key', 'experience_settings');
        $now = now();

        $existing = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->first();

        $decodedExisting = $existing && !empty($existing->setting_value)
            ? (json_decode((string) $existing->setting_value, true) ?: [])
            : [];

        $payload = array_merge($decodedExisting, [
            'experience_mode' => $normalized,
            'version' => (int) config('experience.version', 1),
            'updated_by' => $updatedBy,
            'updated_at' => $now->toIso8601String(),
        ]);

        if ($existing) {
            DB::table('tenant_settings')
                ->where('id', $existing->id)
                ->update([
                    'setting_value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
        } else {
            DB::table('tenant_settings')->insert([
                'tenant_id' => $tenantId,
                'setting_key' => $settingKey,
                'setting_value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return [
            'previous_mode' => $previousMode,
            'experience_mode' => $normalized,
            'changed' => $previousMode !== $normalized,
        ];
    }

    /**
     * Resolusi role efektif pengguna pada tenant/cabang aktif (selaras dengan AUTH-02 & AUTH-03).
     * Bila branchId tidak diberikan, hanya penugasan tingkat tenant (branch_id IS NULL) yang dihitung
     * agar role admin cabang tertentu tidak melebar ke seluruh tenant.
     */
    public function resolveEffectiveRole(User $user, int $tenantId, ?int $branchId = null): string
    {
        $globalRole = $this->normalizeRole((string) ($user->role ?? 'cashier'));
        if ($globalRole === 'super_admin') {
            return 'super_admin';
        }

        $isTenantOwner = DB::connection('platform')->table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $user->id)
            ->exists();

        if ($isTenantOwner) {
            return 'owner';
        }

        $hasTenantAssignments = DB::table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->exists();

        if ($hasTenantAssignments) {
            $query = DB::table('user_role_assignments as ura')
                ->join('roles as r', 'r.id', '=', 'ura.role_id')
                ->where('ura.tenant_id', $tenantId)
                ->where('ura.user_id', $user->id);

            if ($branchId !== null && $branchId > 0) {
                $query->where(function ($sub) use ($branchId) {
                    $sub->whereNull('ura.branch_id')
                        ->orWhere('ura.branch_id', $branchId);
                });
            } else {
                $query->whereNull('ura.branch_id');
            }

            $roleNames = $query
                ->pluck('r.name')
                ->map(fn ($name) => $this->normalizeRole((string) $name))
                ->all();

            foreach (['owner', 'admin', 'supervisor', 'cashier'] as $priority) {
                if (in_array($priority, $roleNames, true)) {
                    return $priority;
                }
            }

            return 'cashier';
        }

        return $globalRole;
    }

    /**
     * Apakah user berhak mengubah Experience Mode tingkat tenant?
     * Wajib memiliki hak tingkat tenant (super_admin, owner resmi tenant, atau admin tingkat tenant
     * dengan branch_id IS NULL). Admin khusus 1 cabang (branch_id NOT NULL) TIDAK diizinkan.
     */
    public function canManageExperienceSettings(User $user, int $tenantId): bool
    {
        if (!$user->canAccessTenant($tenantId)) {
            return false;
        }

        $globalRole = $this->normalizeRole((string) ($user->role ?? 'cashier'));
        if ($globalRole === 'super_admin') {
            return true;
        }

        $isTenantOwner = DB::connection('platform')->table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $user->id)
            ->exists();

        if ($isTenantOwner) {
            return true;
        }

        $hasTenantAssignments = DB::table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->exists();

        if ($hasTenantAssignments) {
            $tenantWideRoles = DB::table('user_role_assignments as ura')
                ->join('roles as r', 'r.id', '=', 'ura.role_id')
                ->where('ura.tenant_id', $tenantId)
                ->where('ura.user_id', $user->id)
                ->whereNull('ura.branch_id')
                ->pluck('r.name')
                ->map(fn ($name) => $this->normalizeRole((string) $name))
                ->all();

            return count(array_intersect($tenantWideRoles, ['owner', 'admin'])) > 0;
        }

        return in_array($globalRole, ['owner', 'admin'], true);
    }

    /**
     * Bangun konfigurasi Experience final untuk frontend berdasarkan:
     * 1. Tenant active mode
     * 2. Effective entitlements dari TenantEntitlementService
     * 3. Effective role pengguna pada tenant/cabang
     */
    public function buildConfiguration(int $tenantId, User $user, ?int $branchId = null): array
    {
        $meta = $this->getTenantSettingMeta($tenantId);
        $modeCode = $meta['experience_mode'];
        $modesConfig = (array) config('experience.modes', []);
        $profile = $modesConfig[$modeCode] ?? $modesConfig['business'];

        $entitlements = $this->entitlementService->getEffectiveEntitlements($tenantId);
        $entitlementDetails = $this->entitlementService->getEntitlementDetails($tenantId);
        $modulesMap = (array) ($entitlements['modules'] ?? []);
        $featuresMap = (array) ($entitlementDetails['features'] ?? []);
        $effectiveFeatures = (array) ($entitlementDetails['effective_features'] ?? []);

        $hasAnyFeature = static function (array $keys) use ($featuresMap): bool {
            foreach ($keys as $k) {
                if (!empty($featuresMap[$k]['enabled'])) {
                    return true;
                }
            }
            return false;
        };

        $navFeatureRequirements = [
            'pos' => ['pos.cashier_checkout'],
            'sales_history' => ['pos.sales_history'],
            'dashboard' => ['reporting.sales_summary'],
            'reports' => ['reporting.sales_summary'],
            'catalog' => ['catalog.products'],
            'inventory' => ['inventory.stock_balance'],
            'crm' => ['crm.customers'],
            'procurement' => ['procurement.quick_purchase', 'procurement.purchase_order', 'procurement.suppliers'],
            'finance' => ['accounting.cash_accounts', 'accounting.expenses', 'accounting.receivables_payables', 'accounting.general_ledger'],
            'omnichannel' => ['omnichannel.online_store', 'omnichannel.order_queue', 'omnichannel.marketplace_sync'],
        ];

        $effectiveRole = $this->resolveEffectiveRole($user, $tenantId, $branchId);
        $roleTabsMap = (array) config('experience.role_tabs', []);
        $allowedTabs = (array) ($roleTabsMap[$effectiveRole] ?? $roleTabsMap['cashier'] ?? []);

        $rawNav = (array) ($profile['navigation'] ?? []);
        usort($rawNav, static fn (array $a, array $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));

        $visibleNavigation = [];
        $hiddenByMode = [];

        foreach ($rawNav as $item) {
            $tabId = (string) ($item['id'] ?? '');
            if ($tabId === '') {
                continue;
            }

            // 1. Cek role permission (navigasi UI)
            $roleAllowed = in_array($tabId, $allowedTabs, true);
            if (!$roleAllowed) {
                continue;
            }

            // 2. Cek entitlement fitur efektif dari TenantEntitlementService (fallback ke modulesMap untuk tab non-katalog)
            $requiredEntitlement = $item['required_entitlement'] ?? null;
            $requiredFeatureKeys = $navFeatureRequirements[$tabId] ?? null;
            if ($requiredFeatureKeys !== null) {
                $entitlementAllowed = $hasAnyFeature($requiredFeatureKeys);
            } else {
                $entitlementAllowed = $requiredEntitlement === null
                    ? true
                    : (bool) ($modulesMap[$requiredEntitlement] ?? false);
            }

            if (!$entitlementAllowed) {
                continue;
            }

            // 3. Cek visibilitas mode pengalaman
            $modeVisible = (bool) ($item['visible'] ?? true);
            if (!$modeVisible) {
                $hiddenByMode[] = $tabId;
                continue;
            }

            $visibleNavigation[] = [
                'id' => $tabId,
                'code' => $tabId,
                'group' => (string) ($item['group'] ?? 'operasional'),
                'group_label' => (string) ($item['group_label'] ?? 'Operasional'),
                'label' => (string) ($item['label'] ?? $tabId),
                'short_label' => (string) ($item['short_label'] ?? $item['label'] ?? $tabId),
                'description' => (string) ($item['description'] ?? ''),
                'route' => (string) ($item['route'] ?? '#/' . str_replace('_', '-', $tabId)),
                'icon' => (string) ($item['icon'] ?? 'circle'),
                'sort_order' => (int) ($item['sort_order'] ?? 0),
                'visible' => true,
                'required_entitlement' => $requiredEntitlement,
            ];
        }

        // Bangun daftar 3 slot pendukung Mobile Bottom Nav (di luar tombol Kasir & Lainnya)
        $visibleIds = array_column($visibleNavigation, 'id');
        $preferredMap = (array) ($profile['mobile_preferred_tabs'] ?? []);
        $preferred = (array) ($preferredMap[$effectiveRole] ?? $preferredMap['default'] ?? ['dashboard', 'catalog', 'reports']);

        $mobilePrimaryTabs = [];
        foreach ($preferred as $candidateId) {
            if ($candidateId !== 'pos' && in_array($candidateId, $visibleIds, true) && !in_array($candidateId, $mobilePrimaryTabs, true)) {
                $mobilePrimaryTabs[] = $candidateId;
            }
            if (count($mobilePrimaryTabs) >= 3) {
                break;
            }
        }
        // Lengkapi jika kurang dari 3 slot dari menu lain yang terlihat (kecuali pos)
        if (count($mobilePrimaryTabs) < 3) {
            foreach ($visibleIds as $fallbackId) {
                if ($fallbackId !== 'pos' && !in_array($fallbackId, $mobilePrimaryTabs, true)) {
                    $mobilePrimaryTabs[] = $fallbackId;
                }
                if (count($mobilePrimaryTabs) >= 3) {
                    break;
                }
            }
        }

        // Filter widget dashboard sesuai effective features & role terkait
        $dashboardConfig = (array) ($profile['dashboard'] ?? []);
        $rawWidgets = (array) ($dashboardConfig['widgets'] ?? []);
        $filteredWidgets = array_values(array_filter($rawWidgets, static function (string $widget) use ($hasAnyFeature, $effectiveRole): bool {
            if ($effectiveRole === 'cashier' && in_array($widget, ['gross_profit', 'estimated_profit', 'ar_ap_summary', 'recorded_expenses', 'export_report', 'daily_summary'], true)) {
                return false;
            }
            return match ($widget) {
                'ar_ap_summary' => $hasAnyFeature(['accounting.receivables_payables']),
                'recorded_expenses' => $hasAnyFeature(['accounting.expenses']),
                'export_report' => $hasAnyFeature(['reporting.csv_export']),
                'daily_summary' => $hasAnyFeature(['reporting.scheduled_summary']),
                default => $hasAnyFeature(['reporting.sales_summary']),
            };
        }));

        // Filter daftar laporan sesuai mode, effective feature_key, dan peran efektif pengguna
        $reportFeatureMap = [
            'sales_summary' => ['reporting.sales_summary'],
            'sales_by_payment' => ['reporting.sales_summary'],
            'sales_by_cashier' => ['reporting.sales_summary'],
            'sales_by_product' => ['reporting.sales_summary'],
            'sales_by_customer' => ['crm.customers'],
            'sales_discounts_returns' => ['pos.sales_return'],
            'sales_returns' => ['pos.sales_return'],
            'inventory_valuation' => ['reporting.inventory_reports'],
            'inventory_stock_card' => ['reporting.inventory_reports'],
            'inventory_turnover' => ['reporting.inventory_reports'],
            'inventory_critical' => ['reporting.inventory_reports'],
            'inventory_opname' => ['inventory.stock_opname'],
            'inventory_consolidation' => ['inventory.multi_warehouse'],
            'inventory_by_branch' => ['inventory.multi_warehouse'],
            'inventory_transfers' => ['inventory.stock_transfer'],
            'procurement_orders' => ['procurement.purchase_order'],
            'procurement_by_supplier' => ['procurement.purchase_order'],
            'finance_pnl' => ['accounting.profit_loss'],
            'finance_cashflow' => ['accounting.cash_accounts'],
            'finance_ar_ap' => ['accounting.receivables_payables'],
            'finance_tax' => ['tax.basic_tax'],
        ];

        $reportCatalog = (array) config('experience.report_catalog', []);
        $rawReports = (array) ($profile['reports'] ?? array_keys($reportCatalog));
        $visibleReports = array_values(array_filter($rawReports, static function (string $reportId) use ($reportCatalog, $reportFeatureMap, $hasAnyFeature, $modulesMap, $effectiveRole): bool {
            $meta = $reportCatalog[$reportId] ?? null;
            if (!is_array($meta)) {
                return false;
            }

            $allowedRoles = (array) ($meta['allowed_roles'] ?? []);
            if (!empty($allowedRoles) && !in_array($effectiveRole, $allowedRoles, true)) {
                return false;
            }

            if (isset($reportFeatureMap[$reportId])) {
                return $hasAnyFeature($reportFeatureMap[$reportId]);
            }

            $reqEntitlement = $meta['required_entitlement'] ?? null;
            if ($reqEntitlement && empty($modulesMap[$reqEntitlement])) {
                return false;
            }

            return true;
        }));

        $allowedModes = $this->getAllowedModesForPlan(
            $entitlements['plan_code'] ?? 'FREE',
            $entitlements['subscription_status'] ?? null
        );
        $requiredPlanMap = [
            'simple' => 'FREE',
            'business' => 'BUSINESS',
            'professional' => 'PRO',
        ];

        $availableModes = [];
        foreach (self::VALID_MODES as $code) {
            if (!isset($modesConfig[$code])) {
                continue;
            }
            $m = $modesConfig[$code];
            $availableModes[] = [
                'code' => $m['code'],
                'name' => $m['name'],
                'tagline' => $m['tagline'] ?? '',
                'description' => $m['description'] ?? '',
                'highlights' => $m['highlights'] ?? [],
                'is_unlocked' => in_array($code, $allowedModes, true),
                'required_plan' => $requiredPlanMap[$code] ?? 'FREE',
            ];
        }

        $businessType = $this->getTenantBusinessType($tenantId);
        $businessProfile = $this->getBusinessTypePreset($businessType);
        $operationalSettings = $this->getTenantOperationalSettings($tenantId);

        $tenant = DB::connection('platform')->table('tenants')->where('id', $tenantId)->select('id', 'name', 'slug')->first();

        return [
            'tenant' => [
                'id' => $tenantId,
                'name' => $tenant?->name ?? 'SalamPOS Store',
                'slug' => $tenant?->slug ?? null,
                'business_type' => $businessType,
            ],
            'business_type' => $businessType,
            'business_profile' => $businessProfile,
            'available_business_types' => $this->getAllBusinessTypePresets(),
            'operational_settings' => $operationalSettings,
            'experience' => [
                'mode' => $profile['code'],
                'name' => $profile['name'],
                'tagline' => $profile['tagline'] ?? '',
                'description' => $profile['description'] ?? '',
                'is_default' => $meta['is_default'],
                'version' => $meta['version'],
                'ui' => $profile['ui'] ?? [],
            ],
            'available_modes' => $availableModes,
            'navigation' => $visibleNavigation,
            'hidden_by_mode' => $hiddenByMode,
            'mobile_primary_tabs' => $mobilePrimaryTabs,
            'dashboard' => [
                'layout' => (string) ($dashboardConfig['layout'] ?? $profile['code']),
                'title' => (string) ($dashboardConfig['title'] ?? 'Beranda'),
                'subtitle' => (string) ($dashboardConfig['subtitle'] ?? ''),
                'widgets' => $filteredWidgets,
            ],
            'reports' => $visibleReports,
            'workflows' => (array) ($profile['workflows'] ?? []),
            'entitlements' => [
                'lifecycle_state' => $entitlements['lifecycle_state'] ?? 'active',
                'modules' => $modulesMap,
                'effective_features' => $effectiveFeatures,
                'features' => collect($featuresMap)->map(static fn (array $f) => [
                    'feature_key' => $f['feature_key'],
                    'is_enabled' => (bool) ($f['enabled'] ?? false),
                    'feature_type' => $f['feature_type'] ?? 'plan',
                    'source' => array_values(array_unique(array_map(
                        static fn (array $s) => (string) ($s['source'] ?? 'unknown'),
                        (array) ($f['sources'] ?? [])
                    ))),
                ])->all(),
                'plan' => $entitlements['plan'] ?? null,
            ],
            'permissions' => [
                'effective_role' => $effectiveRole,
                'can_manage_experience' => $this->canManageExperienceSettings($user, $tenantId),
            ],
            'user_preferences' => $this->getUserPreferences($tenantId, $user, $visibleIds, $filteredWidgets),
        ];
    }

    public function getDefaultUserPreferences(): array
    {
        return [
            'favorite_menus' => [],
            'menu_order' => [],
            'hidden_dashboard_widgets' => [],
            'dashboard_widget_order' => [],
            'theme' => 'light',
            'font_scale' => 'base',
            'ui_density' => 'comfortable',
            'default_tab' => null,
            'show_product_photos' => true,
            'catalog_view_mode' => 'card',
            'sidebar_collapsed' => false,
        ];
    }

    protected function userPreferencesSettingKey(int $userId): string
    {
        return 'user_preferences_' . $userId;
    }

    protected function readRawUserPreferences(int $tenantId, User $user): array
    {
        $defaults = $this->getDefaultUserPreferences();
        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $this->userPreferencesSettingKey((int) $user->id))
            ->first();

        if (!$row || empty($row->setting_value)) {
            return $defaults;
        }

        $decoded = json_decode((string) $row->setting_value, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        return array_merge($defaults, $decoded);
    }

    /**
     * @param  array<int, string>  $allowedNavIds
     * @param  array<int, string>  $allowedWidgets
     */
    public function getUserPreferences(int $tenantId, User $user, array $allowedNavIds, array $allowedWidgets): array
    {
        $raw = $this->readRawUserPreferences($tenantId, $user);

        $favoriteMenus = array_values(array_unique(array_filter(
            array_map(static fn ($v) => (string) $v, (array) ($raw['favorite_menus'] ?? []))
        )));
        $menuOrder = array_values(array_unique(array_filter(
            array_map(static fn ($v) => (string) $v, (array) ($raw['menu_order'] ?? []))
        )));
        $hiddenWidgets = array_values(array_unique(array_filter(
            array_map(static fn ($v) => (string) $v, (array) ($raw['hidden_dashboard_widgets'] ?? []))
        )));
        $widgetOrder = array_values(array_unique(array_filter(
            array_map(static fn ($v) => (string) $v, (array) ($raw['dashboard_widget_order'] ?? []))
        )));

        $effectiveFavorites = array_values(array_intersect($favoriteMenus, $allowedNavIds));
        $effectiveMenuOrder = array_values(array_intersect($menuOrder, $allowedNavIds));

        $orderedWidgets = [];
        foreach ($widgetOrder as $w) {
            if (in_array($w, $allowedWidgets, true) && !in_array($w, $orderedWidgets, true)) {
                $orderedWidgets[] = $w;
            }
        }
        foreach ($allowedWidgets as $w) {
            if (!in_array($w, $orderedWidgets, true)) {
                $orderedWidgets[] = $w;
            }
        }
        $effectiveWidgets = array_values(array_filter(
            $orderedWidgets,
            static fn (string $w): bool => !in_array($w, $hiddenWidgets, true)
        ));

        $rawDefaultTab = !empty($raw['default_tab']) ? (string) $raw['default_tab'] : null;
        $effectiveDefaultTab = ($rawDefaultTab !== null && in_array($rawDefaultTab, $allowedNavIds, true))
            ? $rawDefaultTab
            : null;

        return [
            'favorite_menus' => $favoriteMenus,
            'effective_favorite_menus' => $effectiveFavorites,
            'menu_order' => $menuOrder,
            'effective_menu_order' => $effectiveMenuOrder,
            'hidden_dashboard_widgets' => $hiddenWidgets,
            'dashboard_widget_order' => $widgetOrder,
            'effective_dashboard_widgets' => $effectiveWidgets,
            'theme' => in_array($raw['theme'] ?? 'light', ['light', 'dark'], true) ? $raw['theme'] : 'light',
            'font_scale' => in_array($raw['font_scale'] ?? 'base', ['sm', 'base', 'lg'], true) ? $raw['font_scale'] : 'base',
            'ui_density' => in_array($raw['ui_density'] ?? 'comfortable', ['comfortable', 'compact'], true) ? $raw['ui_density'] : 'comfortable',
            'default_tab' => $rawDefaultTab,
            'effective_default_tab' => $effectiveDefaultTab,
            'show_product_photos' => (bool) ($raw['show_product_photos'] ?? true),
            'catalog_view_mode' => in_array($raw['catalog_view_mode'] ?? 'card', ['card', 'list'], true) ? $raw['catalog_view_mode'] : 'card',
            'sidebar_collapsed' => (bool) ($raw['sidebar_collapsed'] ?? false),
        ];
    }

    public function updateUserPreferences(int $tenantId, User $user, array $input, ?int $branchId = null): array
    {
        $existing = $this->readRawUserPreferences($tenantId, $user);
        $allowedKeys = array_keys($this->getDefaultUserPreferences());

        $merged = $existing;
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $input)) {
                $merged[$key] = $input[$key];
            }
        }

        $now = now();
        $settingKey = $this->userPreferencesSettingKey((int) $user->id);
        $exists = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $settingKey)
            ->exists();

        $payload = [
            'setting_value' => json_encode($merged, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($exists) {
            DB::table('tenant_settings')
                ->where('tenant_id', $tenantId)
                ->where('setting_key', $settingKey)
                ->update($payload);
        } else {
            DB::table('tenant_settings')->insert(array_merge($payload, [
                'tenant_id' => $tenantId,
                'setting_key' => $settingKey,
                'created_at' => $now,
            ]));
        }

        return $this->buildConfiguration($tenantId, $user, $branchId);
    }

    public function resetUserPreferences(int $tenantId, User $user, ?int $branchId = null): array
    {
        DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $this->userPreferencesSettingKey((int) $user->id))
            ->delete();

        return $this->buildConfiguration($tenantId, $user, $branchId);
    }

    protected function normalizeRole(string $rawRole): string
    {
        $role = strtolower(trim($rawRole));

        return match ($role) {
            'super_admin', 'superadmin', 'platform_admin' => 'super_admin',
            'owner', 'pemilik' => 'owner',
            'admin', 'admin_toko', 'store_admin', 'manager' => 'admin',
            'supervisor', 'spv' => 'supervisor',
            default => 'cashier',
        };
    }
}
