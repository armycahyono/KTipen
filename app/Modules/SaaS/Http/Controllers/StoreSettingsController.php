<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class StoreSettingsController
{
    protected function resolveTenantId(Request $request): int
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);

        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        if ($user && !$user->canAccessTenant($tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke tenant ini.');
        }

        return $tenantId;
    }

    protected function isAdminRole(Request $request): bool
    {
        $user = $request->user();
        if (!$user) {
            return false;
        }

        $globalRole = strtolower((string) ($user->role ?? 'cashier'));
        if ($globalRole === 'super_admin') {
            return true;
        }

        $tenantId = (int) ($user->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0 || !$user->canAccessTenant($tenantId)) {
            return false;
        }

        // Owner resmi tenant selalu memiliki hak admin pada tenant tersebut
        $isTenantOwner = DB::connection('platform')->table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $user->id)
            ->exists();
        if ($isTenantOwner) {
            return true;
        }

        // AUTH-02: Bila user memiliki user_role_assignments pada tenant aktif, gunakan role efektif pada tenant/cabang tersebut
        $hasTenantAssignments = DB::table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->exists();

        if ($hasTenantAssignments) {
            $branchId = $request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null;
            $roleNames = DB::table('user_role_assignments as ura')
                ->join('roles as r', 'r.id', '=', 'ura.role_id')
                ->where('ura.tenant_id', $tenantId)
                ->where('ura.user_id', $user->id)
                ->when($branchId, function ($q) use ($branchId) {
                    $q->where(function ($sub) use ($branchId) {
                        $sub->whereNull('ura.branch_id')
                            ->orWhere('ura.branch_id', $branchId);
                    });
                })
                ->pluck('r.name')
                ->map(static fn ($name) => strtolower((string) $name))
                ->all();

            return count(array_intersect($roleNames, ['owner', 'admin', 'manager', 'supervisor'])) > 0;
        }

        return in_array($globalRole, ['owner', 'admin', 'manager', 'supervisor'], true);
    }

    protected function forbidNonAdmin(): JsonResponse
    {
        return ApiResponse::error(
            title: 'Akses Ditolak',
            message: 'Hanya Owner / Admin Toko yang berhak mengubah Pengaturan Toko.',
            statusCode: Response::HTTP_FORBIDDEN,
            errorCode: 'ERR_ADMIN_ONLY_SETTINGS'
        );
    }

    protected function getJsonSetting(int $tenantId, string $key, array $default): array
    {
        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', $key)
            ->first();

        if (!$row || empty($row->setting_value)) {
            return $default;
        }

        $decoded = json_decode((string) $row->setting_value, true);
        return is_array($decoded) ? ($decoded + $default) : $default;
    }

    protected function putJsonSetting(int $tenantId, string $key, array $value): void
    {
        DB::connection('operational')->table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => $key],
            [
                'setting_value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /**
     * Sub-query daftar user_id yang menjadi anggota aktif pada tenant tertentu.
     * Tabel users tidak memiliki kolom tenant_id; keanggotaan toko disimpan di tenant_users.
     */
    protected function tenantMemberIds(int $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('tenant_users')
            ->select('user_id')
            ->where('tenant_id', $tenantId)
            ->where('membership_status', 'active');
    }

    protected function isUserActiveInMultipleTenants(int $userId): bool
    {
        return DB::table('tenant_users')
            ->where('user_id', $userId)
            ->where('membership_status', 'active')
            ->distinct('tenant_id')
            ->count('tenant_id') > 1;
    }

    protected function revokeTenantScopedTokens(User $user, int $tenantId): int
    {
        $hasMultipleTenants = DB::table('tenant_users')
            ->where('user_id', $user->id)
            ->distinct('tenant_id')
            ->count('tenant_id') > 1;

        if ($hasMultipleTenants) {
            return $user->tokens()
                ->where('abilities', 'like', "%\"tenant:{$tenantId}\"%")
                ->delete();
        }

        return $user->tokens()->delete();
    }

    protected function isTenantOwnerUser(int $tenantId, ?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower((string) ($user->role ?? ''));
        if ($role === 'super_admin') {
            return true;
        }

        return DB::table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $user->id)
            ->exists();
    }

    public function index(Request $request, ?TenantEntitlementService $entitlementService = null): JsonResponse
    {
        $entitlementService ??= app(TenantEntitlementService::class);
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();
        $allowedBranchIds = $user ? $user->accessibleBranchIds($tenantId) : null;

        $tenant = DB::connection('platform')->table('tenants')->where('id', $tenantId)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Toko Tidak Ditemukan',
                message: 'Data toko tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND
            );
        }

        $profileMeta = $this->getJsonSetting($tenantId, 'store_operational_settings', [
            'slogan' => 'Kasir Ringkas & Andal untuk UMKM',
            'receipt_footer' => 'Terima kasih telah berbelanja!',
        ]);

        $branchesQuery = DB::connection('operational')
            ->table('branches')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderByDesc('is_default')
            ->orderBy('id');

        if ($allowedBranchIds !== null) {
            if (empty($allowedBranchIds)) {
                $branchesQuery->whereRaw('1 = 0');
            } else {
                $branchesQuery->whereIn('id', $allowedBranchIds);
            }
        }

        $branches = $branchesQuery
            ->get(['id', 'code', 'name', 'phone', 'address', 'is_default', 'status'])
            ->map(static fn ($b): array => [
                'id' => (int) $b->id,
                'branch_code' => (string) $b->code,
                'code' => (string) $b->code,
                'name' => (string) $b->name,
                'phone' => $b->phone,
                'address' => $b->address,
                'is_main_branch' => (bool) $b->is_default,
                'is_default' => (bool) $b->is_default,
                'status' => (string) $b->status,
            ])
            ->values();

        $shiftSettings = $this->getJsonSetting($tenantId, 'store_shift_settings', [
            'require_open_shift' => true,
            'default_opening_cash' => 100000,
        ]);

        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);

        $taxSettings = $this->getJsonSetting($tenantId, 'store_tax_settings', [
            'tax_enabled' => false,
            'tax_name' => 'PPN',
            'tax_rate' => 0,
            'tax_inclusive' => false,
            'rounding_mode' => 0,
            'rounding_label' => 'Pembulatan Kasir',
            'rounding_direction' => 'nearest',
        ]);

        $paymentMethods = DB::connection('operational')
            ->table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'type', 'is_cash', 'is_active', 'sort_order'])
            ->map(static fn ($pm): array => [
                'id' => (int) $pm->id,
                'code' => (string) $pm->code,
                'name' => (string) $pm->name,
                'type' => (string) $pm->type,
                'is_cash' => (bool) $pm->is_cash,
                'is_active' => (bool) $pm->is_active,
                'sort_order' => (int) $pm->sort_order,
            ])
            ->values();

        return ApiResponse::success([
            'profile' => [
                'id' => (int) $tenant->id,
                'name' => (string) $tenant->name,
                'slug' => (string) ($tenant->slug ?? ''),
                'email' => $tenant->email ?? null,
                'phone' => $tenant->phone ?? null,
                'address' => $tenant->address ?? null,
                'logo' => null,
                'slogan' => $profileMeta['slogan'] ?? '',
                'receipt_footer' => $profileMeta['receipt_footer'] ?? '',
            ],
            'branches' => $branches,
            'employees' => [],
            'shift_settings' => $shiftSettings,
            'tax_settings' => $taxSettings,
            'pos_settings' => $posSettings,
            'payment_methods' => $paymentMethods,
        ], 'Pengaturan toko berhasil diambil.');
    }

    public function updateProfile(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'slogan' => ['nullable', 'string', 'max:200'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('logo')) {
            if (!$entitlementService->hasFeature($tenantId, 'store.logo')) {
                return ApiResponse::error(
                    title: 'Fitur Tidak Termasuk dalam Paket',
                    message: 'Paket langganan atau add-on toko Anda belum mencakup fitur unggah Logo Toko Kustom (store.logo).',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'FEATURE_NOT_AVAILABLE',
                    errors: ['feature_keys' => ['store.logo']]
                );
            }

            $metering = app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class);
            $maxStorageGb = (float) $entitlementService->getQuota($tenantId, 'max_storage_gb');
            $incomingSize = (int) ($request->file('logo')->getSize() ?? 0);
            if ($storageErr = $metering->checkStorageQuota($tenantId, $incomingSize, $maxStorageGb)) {
                return ApiResponse::error(
                    title: $storageErr['title'],
                    message: $storageErr['message'],
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: $storageErr['code']
                );
            }
        }

        $oldMeta = $this->getJsonSetting($tenantId, 'store_operational_settings', [
            'slogan' => '',
            'receipt_footer' => '',
        ]);

        if (
            array_key_exists('receipt_footer', $validated)
            && trim((string) ($validated['receipt_footer'] ?? '')) !== ''
            && trim((string) ($validated['receipt_footer'] ?? '')) !== trim((string) ($oldMeta['receipt_footer'] ?? ''))
            && !$entitlementService->hasFeature($tenantId, 'pos.receipt_customization')
        ) {
            return ApiResponse::error(
                title: 'Fitur Tidak Termasuk dalam Paket',
                message: 'Paket langganan atau add-on toko Anda belum mencakup Kustomisasi Template Struk (pos.receipt_customization).',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['pos.receipt_customization']]
            );
        }

        $oldTenant = DB::table('tenants')->where('id', $tenantId)->first();

        $updateData = [
            'name' => trim($validated['name']),
            'legal_name' => array_key_exists('legal_name', $validated) ? $validated['legal_name'] : $oldTenant?->legal_name,
            'tax_number' => array_key_exists('tax_number', $validated) ? $validated['tax_number'] : $oldTenant?->tax_number,
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'address' => array_key_exists('address', $validated) ? $validated['address'] : $oldTenant?->address,
            'updated_at' => now(),
        ];

        $newLogoPath = null;
        $newLogoBytes = 0;
        $oldLogoPath = $oldTenant?->logo;
        $metering = app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class);

        if ($request->hasFile('logo')) {
            // 1. Simpan file logo baru terlebih dahulu
            $newLogoPath = $request->file('logo')->store("tenants/{$tenantId}/branding", 'public');
            $newLogoBytes = (int) ($request->file('logo')->getSize() ?? 0);
            $updateData['logo'] = $newLogoPath;
        }

        // 2. Jalankan pembaruan DB dan counter storage baru dalam transaksi
        try {
            DB::transaction(function () use ($tenantId, $updateData, $validated, $oldMeta, $newLogoPath, $newLogoBytes, $metering) {
                DB::table('tenants')->where('id', $tenantId)->update($updateData);

                $this->putJsonSetting($tenantId, 'store_operational_settings', [
                    'slogan' => array_key_exists('slogan', $validated) ? ($validated['slogan'] ?? '') : ($oldMeta['slogan'] ?? ''),
                    'receipt_footer' => array_key_exists('receipt_footer', $validated) ? ($validated['receipt_footer'] ?? '') : ($oldMeta['receipt_footer'] ?? ''),
                ]);

                if ($newLogoPath !== null && $newLogoBytes > 0) {
                    $metering->recordStorageDelta($tenantId, $newLogoBytes);
                }
            });
        } catch (\Throwable $e) {
            // 3. Jika transaksi DB gagal, hapus file logo baru sebagai kompensasi
            if ($newLogoPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($newLogoPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($newLogoPath);
            }
            throw $e;
        }

        // 4 & 5. Setelah commit berhasil, hapus logo lama dan kurangi counter hanya jika penghapusan berhasil
        if ($newLogoPath !== null && !empty($oldLogoPath) && $oldLogoPath !== $newLogoPath) {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($oldLogoPath)) {
                $oldLogoBytes = (int) \Illuminate\Support\Facades\Storage::disk('public')->size($oldLogoPath);
                if (\Illuminate\Support\Facades\Storage::disk('public')->delete($oldLogoPath) && $oldLogoBytes > 0) {
                    $metering->recordStorageDelta($tenantId, -$oldLogoBytes);
                }
            }
        }

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'STORE_PROFILE_UPDATED',
            "Memperbarui profil & identitas toko \"{$updateData['name']}\".",
            'important',
            'Tenant',
            $tenantId,
            $oldTenant ? [
                'name' => $oldTenant->name,
                'phone' => $oldTenant->phone,
                'email' => $oldTenant->email,
                'address' => $oldTenant->address,
            ] : [],
            [
                'name' => $updateData['name'],
                'phone' => $updateData['phone'],
                'email' => $updateData['email'],
                'address' => $updateData['address'],
            ]
        );

        return $this->index($request);
    }

    public function entitlements(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        return ApiResponse::success(
            $entitlementService->getEffectiveEntitlements($tenantId),
            'Informasi paket langganan, kuota, dan modul aktif.'
        );
    }

    public function subscriptionPlans(TenantEntitlementService $entitlementService): JsonResponse
    {
        $entitlementService->ensureCanonicalModules();
        $allModules = DB::table('modules')->where('is_active', true)->orderBy('id')->get()->keyBy('id');

        $plans = DB::table('subscription_plans')
            ->where('is_active', true)
            ->when(
                Schema::hasColumn('subscription_plans', 'is_available_for_new'),
                fn ($q) => $q->where('is_available_for_new', true)
            )
            ->orderBy('price_monthly')
            ->get()
            ->map(function ($plan) use ($allModules) {
                $ents = DB::table('plan_entitlements')
                    ->where('subscription_plan_id', $plan->id)
                    ->pluck('entitlement_value', 'entitlement_key');

                $priceMonthly = (float) $plan->price_monthly;
                $priceYearly = (float) $plan->price_yearly;
                $rawTiers = isset($ents['billing_tiers']) ? json_decode($ents['billing_tiers'], true) : null;

                $tiers = $this->buildActiveBillingTiers($priceMonthly, $priceYearly, is_array($rawTiers) ? $rawTiers : null);

                $moduleIds = DB::table('plan_modules')
                    ->where('subscription_plan_id', $plan->id)
                    ->pluck('module_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if (empty($moduleIds)) {
                    $moduleIds = $allModules->keys()->map(fn ($id) => (int) $id)->all();
                }

                $mappedFeatures = DB::table('plan_features as pf')
                    ->join('features as f', 'f.id', '=', 'pf.feature_id')
                    ->where('pf.subscription_plan_id', $plan->id)
                    ->where('pf.is_enabled', true)
                    ->where('f.is_active', true)
                    ->where('f.feature_type', '!=', 'future')
                    ->orderBy('f.id')
                    ->pluck('f.name')
                    ->values()
                    ->all();

                return [
                    'id' => (int) $plan->id,
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'description' => $plan->description ?: '',
                    'price_monthly' => $priceMonthly,
                    'price_yearly' => $priceYearly,
                    'max_branches' => (int) ($ents['max_branches'] ?? 1),
                    'max_warehouses' => (int) ($ents['max_warehouses'] ?? 1),
                    'max_cashiers' => (int) ($ents['max_cashiers'] ?? 2),
                    'max_products' => (int) ($ents['max_products'] ?? 0),
                    'grace_period_days' => (int) ($ents['grace_period_days'] ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS),
                    'billing_tiers' => $tiers,
                    'module_names' => collect($moduleIds)->map(fn ($id) => $allModules[$id]->name ?? null)->filter()->values()->all(),
                    'mapped_features' => $mappedFeatures,
                ];
            });

        return ApiResponse::success($plans, 'Daftar paket langganan tersedia.');
    }

    public function requestSubscriptionChange(Request $request): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'duration_months' => ['required', 'integer', 'in:1,12'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = DB::table('subscription_plans')->where('id', $validated['subscription_plan_id'])->first();
        $tenant = DB::table('tenants')->where('id', $tenantId)->first();

        $id = DB::table('system_notifications')->insertGetId([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()?->id,
            'template_id' => null,
            'title' => "Permintaan Paket {$plan->name} ({$validated['duration_months']} Bulan)",
            'body' => "Toko \"{$tenant?->name}\" mengajukan perpanjangan/upgrade ke paket {$plan->name} selama {$validated['duration_months']} bulan." . (!empty($validated['notes']) ? " Catatan: {$validated['notes']}" : ''),
            'category' => 'system',
            'channel' => 'in_app',
            'action_url' => 'high',
            'source_type' => 'support_ticket',
            'source_id' => $validated['subscription_plan_id'],
            'is_read' => false,
            'delivery_status' => 'pending',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('activity_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'user_id' => $request->user()?->id,
            'module' => 'saas',
            'action' => 'SUBSCRIPTION_RENEWAL_REQUESTED',
            'description' => "Toko \"{$tenant?->name}\" mengajukan paket {$plan->name} ({$validated['duration_months']} bulan).",
            'subject_type' => 'SubscriptionPlan',
            'subject_id' => $plan->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return ApiResponse::success([
            'request_id' => $id,
            'ticket_code' => 'TKT-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
        ], 'Permintaan perpanjangan/upgrade paket berhasil dikirim ke Tim Platform SalamPOS.', Response::HTTP_CREATED);
    }

    private function buildActiveBillingTiers(float $priceMonthly, float $priceYearly, ?array $rawTiers): array
    {
        $monthlyFinal = round($priceMonthly);
        $yearlyNormal = round($priceMonthly * 12);
        $yearlyFinal = $priceYearly > 0 ? round($priceYearly) : $yearlyNormal;

        return [
            [
                'months' => 1,
                'label' => 'Bulanan (1 Bulan)',
                'normal_price' => $monthlyFinal,
                'final_price' => $monthlyFinal,
                'savings_amount' => 0,
                'savings_percent' => 0,
            ],
            [
                'months' => 12,
                'label' => 'Tahunan (12 Bulan)',
                'normal_price' => $yearlyNormal,
                'final_price' => $yearlyFinal,
                'savings_amount' => 0,
                'savings_percent' => 0,
            ],
        ];
    }

    public function storeBranch(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();
        if ($user && $user->accessibleBranchIds($tenantId) !== null) {
            return ApiResponse::error(
                title: 'Akses Cabang Terbatas',
                message: 'Admin khusus cabang tidak dapat menambah cabang baru.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_BRANCH_SCOPED_FORBIDDEN'
            );
        }

        if ($quotaErr = $entitlementService->checkQuota($tenantId, 'branches')) {
            return ApiResponse::error(
                title: $quotaErr['title'],
                message: $quotaErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $quotaErr['code']
            );
        }
        if ($whQuotaErr = $entitlementService->checkQuota($tenantId, 'warehouses')) {
            return ApiResponse::error(
                title: $whQuotaErr['title'],
                message: $whQuotaErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $whQuotaErr['code']
            );
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'branch_code' => ['nullable', 'string', 'max:50'],
            'branch_type' => ['nullable', 'in:store,outlet,office,kiosk'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_main_branch' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
            'manager_name' => ['nullable', 'string', 'max:120'],
            'manager_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $code = !empty($validated['branch_code'])
            ? strtoupper(trim($validated['branch_code']))
            : 'BR-' . strtoupper(Str::random(5));

        $id = DB::transaction(function () use ($tenantId, $validated, $code, $request) {
            $branchStatus = $validated['status'] ?? 'active';
            $branchId = DB::table('branches')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_code' => $code,
                'name' => trim($validated['name']),
                'branch_type' => $validated['branch_type'] ?? 'store',
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'timezone' => 'Asia/Jakarta',
                'is_main_branch' => (bool) ($validated['is_main_branch'] ?? false),
                'status' => $branchStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Otomatis buatkan gudang default + relasi branch_warehouse agar cabang baru langsung siap untuk POS
            $warehouseStatus = $branchStatus === 'inactive' ? 'inactive' : 'active';
            $warehouseId = DB::table('warehouses')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_code' => 'WH-' . $code,
                'name' => 'Gudang ' . trim($validated['name']),
                'warehouse_type' => 'sales',
                'address' => $validated['address'] ?? null,
                'is_default' => false,
                'status' => $warehouseStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('branch_warehouse')) {
                DB::table('branch_warehouse')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'warehouse_id' => $warehouseId,
                    'is_default' => true,
                    'status' => $warehouseStatus,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($request->user() && Schema::hasTable('user_warehouse_access')) {
                DB::table('user_warehouse_access')->updateOrInsert(
                    [
                        'tenant_id' => $tenantId,
                        'user_id' => $request->user()->id,
                        'warehouse_id' => $warehouseId,
                    ],
                    [
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            return $branchId;
        });

        $branchMeta = $this->getJsonSetting($tenantId, 'branch_managers_meta', []);
        $branchMeta[(string) $id] = [
            'manager_name' => $validated['manager_name'] ?? '',
            'manager_phone' => $validated['manager_phone'] ?? '',
        ];
        $this->putJsonSetting($tenantId, 'branch_managers_meta', $branchMeta);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'BRANCH_CREATED',
            "Menambahkan cabang baru \"{$validated['name']}\" ({$code}).",
            'important',
            'Branch',
            (int) $id,
            [],
            [
                'name' => trim($validated['name']),
                'branch_type' => $validated['branch_type'] ?? 'store',
                'status' => $validated['status'] ?? 'active',
            ],
            (int) $id
        );

        return ApiResponse::success(['id' => $id], 'Cabang baru berhasil ditambahkan.', Response::HTTP_CREATED);
    }

    public function updateBranch(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $branch = DB::table('branches')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$branch) {
            return ApiResponse::error(title: 'Cabang Tidak Ditemukan', message: 'Data cabang tidak ditemukan.', statusCode: Response::HTTP_NOT_FOUND);
        }

        $user = $request->user();
        if ($user && !$user->canAccessBranch($id, $tenantId)) {
            return ApiResponse::error(
                title: 'Akses Cabang Ditolak',
                message: 'Akun Anda tidak memiliki akses untuk mengubah cabang ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_BRANCH_FORBIDDEN'
            );
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'branch_type' => ['nullable', 'in:store,outlet,office,kiosk'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_main_branch' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
            'manager_name' => ['nullable', 'string', 'max:120'],
            'manager_phone' => ['nullable', 'string', 'max:30'],
        ]);

        DB::table('branches')->where('tenant_id', $tenantId)->where('id', $id)->update([
            'name' => trim($validated['name']),
            'branch_type' => $validated['branch_type'] ?? $branch->branch_type,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'is_main_branch' => array_key_exists('is_main_branch', $validated) ? (bool) $validated['is_main_branch'] : $branch->is_main_branch,
            'status' => $validated['status'] ?? $branch->status,
            'updated_at' => now(),
        ]);

        $branchMeta = $this->getJsonSetting($tenantId, 'branch_managers_meta', []);
        $branchMeta[(string) $id] = [
            'manager_name' => $validated['manager_name'] ?? '',
            'manager_phone' => $validated['manager_phone'] ?? '',
        ];
        $this->putJsonSetting($tenantId, 'branch_managers_meta', $branchMeta);

        $newBranchStatus = $validated['status'] ?? $branch->status;
        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'BRANCH_UPDATED',
            "Memperbarui data cabang \"{$validated['name']}\" (Status: {$newBranchStatus}).",
            'important',
            'Branch',
            $id,
            [
                'name' => $branch->name,
                'branch_type' => $branch->branch_type,
                'status' => $branch->status,
            ],
            [
                'name' => trim($validated['name']),
                'branch_type' => $validated['branch_type'] ?? $branch->branch_type,
                'status' => $newBranchStatus,
            ],
            $id
        );

        return ApiResponse::success(['id' => $id], 'Data cabang berhasil diperbarui.');
    }

    public function storeEmployee(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:cashier,supervisor,admin,owner'],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['sometimes', 'nullable', 'string', 'same:password'],
            'branch_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warehouse_ids' => ['sometimes', 'array'],
            'warehouse_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
        ]);

        $quotaResource = strtolower((string) $validated['role']) === 'cashier' ? 'cashiers' : 'staff';
        if ($quotaErr = $entitlementService->checkQuota($tenantId, $quotaResource)) {
            return ApiResponse::error(
                title: $quotaErr['title'],
                message: $quotaErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $quotaErr['code']
            );
        }

        $authUser = $request->user();
        if (strtolower((string) $validated['role']) === 'owner' && !$this->isTenantOwnerUser($tenantId, $authUser)) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Pemilik toko yang dapat menambahkan akun dengan peran Pemilik.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_OWNER_PROTECTED'
            );
        }

        $allowedBranchIds = $authUser ? $authUser->accessibleBranchIds($tenantId) : null;
        if ($allowedBranchIds !== null) {
            $targetBranchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : 0;
            if ($targetBranchId <= 0 || !in_array($targetBranchId, $allowedBranchIds, true)) {
                return ApiResponse::error(
                    title: 'Akses Cabang Ditolak',
                    message: 'Admin cabang hanya dapat menambahkan karyawan pada cabang yang menjadi hak aksesnya.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_BRANCH_FORBIDDEN'
                );
            }
        }

        $user = DB::transaction(function () use ($validated, $tenantId) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'status' => 'active',
                'password' => Hash::make($validated['password']),
            ]);

            // Ikat karyawan ke tenant aktif agar tidak muncul/tidak bisa diakses toko lain
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $map = $this->getJsonSetting($tenantId, 'employee_branches_meta', []);
            $map[(string) $user->id] = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
            $this->putJsonSetting($tenantId, 'employee_branches_meta', $map);

            if (!empty($validated['branch_id'])) {
                DB::table('user_branch_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'branch_id' => (int) $validated['branch_id'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $activeBranchIds = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->pluck('id');
                $now = now();
                $rows = $activeBranchIds->map(fn ($bid) => [
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'branch_id' => (int) $bid,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                if (!empty($rows)) {
                    DB::table('user_branch_access')->insert($rows);
                }
            }

            if (array_key_exists('warehouse_ids', $validated)) {
                $this->syncEmployeeWarehouseAccess($tenantId, (int) $user->id, $validated['warehouse_ids']);
            }

            return $user;
        });

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'STAFF_CREATED',
            "Menambahkan akun staf \"{$user->name}\" ({$user->email}) dengan peran {$user->role}.",
            'important',
            'User',
            (int) $user->id,
            [],
            [
                'name' => $user->name,
                'role' => $user->role,
                'status' => $user->status,
            ],
            !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );

        return ApiResponse::success($user, 'Akun karyawan berhasil dibuat.', Response::HTTP_CREATED);
    }

    public function updateEmployee(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        // Hanya boleh mengubah karyawan yang benar-benar anggota aktif tenant ini
        $user = User::query()
            ->where('id', $id)
            ->where('role', '!=', 'super_admin')
            ->whereIn('id', $this->tenantMemberIds($tenantId))
            ->first();
        if (!$user) {
            return ApiResponse::error(title: 'Karyawan Tidak Ditemukan', message: 'Akun karyawan tidak ditemukan.', statusCode: Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:cashier,supervisor,admin,owner'],
            'status' => ['required', 'in:active,inactive'],
            'password' => ['nullable', 'string', 'min:8'],
            'password_confirmation' => ['sometimes', 'nullable', 'string', 'same:password'],
            'branch_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warehouse_ids' => ['sometimes', 'array'],
            'warehouse_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
        ]);

        $authUser = $request->user();
        if ($authUser && (int) $authUser->id === (int) $user->id) {
            if ($validated['status'] === 'inactive' || strtolower((string) $validated['role']) !== strtolower((string) $user->role)) {
                return ApiResponse::error(
                    title: 'Aksi Ditolak',
                    message: 'Anda tidak dapat menonaktifkan atau menurunkan peran akun Anda sendiri.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_SELF_LOCKOUT_FORBIDDEN'
                );
            }
        }

        if (!$this->isTenantOwnerUser($tenantId, $authUser)) {
            if (strtolower((string) $validated['role']) === 'owner' || $this->isTenantOwnerUser($tenantId, $user)) {
                return ApiResponse::error(
                    title: 'Akses Ditolak',
                    message: 'Hanya Pemilik toko yang dapat mengelola akun atau peran Pemilik.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_OWNER_PROTECTED'
                );
            }
        }

        $allowedBranchIds = $authUser ? $authUser->accessibleBranchIds($tenantId) : null;
        if ($allowedBranchIds !== null) {
            $employeeBranchMap = $this->getJsonSetting($tenantId, 'employee_branches_meta', []);
            $currentEmpBranch = isset($employeeBranchMap[(string) $user->id]) ? (int) $employeeBranchMap[(string) $user->id] : 0;
            $nextEmpBranch = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : 0;
            if (
                $currentEmpBranch <= 0
                || !in_array($currentEmpBranch, $allowedBranchIds, true)
                || $nextEmpBranch <= 0
                || !in_array($nextEmpBranch, $allowedBranchIds, true)
            ) {
                return ApiResponse::error(
                    title: 'Akses Cabang Ditolak',
                    message: 'Admin cabang tidak dapat mengubah karyawan dari cabang lain.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_BRANCH_FORBIDDEN'
                );
            }
        }

        $oldRole = strtolower((string) $user->role);
        $newRole = strtolower((string) $validated['role']);
        $oldStatus = strtolower((string) $user->status);
        $newStatus = strtolower((string) $validated['status']);

        $oldQuotaGroup = $oldRole === 'cashier' ? 'cashiers' : 'staff';
        $newQuotaGroup = $newRole === 'cashier' ? 'cashiers' : 'staff';

        if ($newStatus === 'active' && ($oldStatus !== 'active' || $oldQuotaGroup !== $newQuotaGroup)) {
            $entitlementService = app(TenantEntitlementService::class);
            if ($quotaErr = $entitlementService->checkQuota($tenantId, $newQuotaGroup)) {
                return ApiResponse::error(
                    title: $quotaErr['title'],
                    message: $quotaErr['message'],
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: $quotaErr['code']
                );
            }
        }

        $oldStaffValues = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'status' => $user->status,
        ];

        $isMultiTenantUser = $this->isUserActiveInMultipleTenants((int) $user->id);
        $incomingEmail = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
        if ($isMultiTenantUser && (($incomingEmail && $incomingEmail !== strtolower((string) $user->email)) || !empty($validated['password']))) {
            return ApiResponse::error(
                title: 'Akun Lintas Toko Dilindungi',
                message: 'Akun ini terdaftar aktif di lebih dari satu toko. Perubahan email atau kata sandi hanya dapat dilakukan oleh pemilik akun melalui Profil Saya.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_MULTI_TENANT_USER_PROTECTED'
            );
        }

        $update = [
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ?? null,
        ];
        if (!$isMultiTenantUser) {
            $update['role'] = $validated['role'];
            $update['status'] = $validated['status'];
        }
        if ($incomingEmail && !$isMultiTenantUser) {
            $update['email'] = $incomingEmail;
        }
        if (!empty($validated['password']) && !$isMultiTenantUser) {
            $update['password'] = Hash::make($validated['password']);
        }
        $user->update($update);

        if (Schema::hasTable('tenant_users')) {
            DB::table('tenant_users')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->update([
                    'membership_status' => $validated['status'],
                    'updated_at' => now(),
                ]);
        }

        // Sinkronkan user_role_assignments agar perubahan role tidak tertutup assignment lama
        if (Schema::hasTable('user_role_assignments') && Schema::hasTable('roles')) {
            DB::table('user_role_assignments')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->delete();

            $targetRoleId = DB::table('roles')
                ->where('tenant_id', $tenantId)
                ->where('name', $newRole)
                ->value('id');

            if ($targetRoleId) {
                DB::table('user_role_assignments')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'role_id' => $targetRoleId,
                    'branch_id' => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                    'assigned_by' => $authUser?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (!empty($validated['password']) || $validated['status'] === 'inactive' || $oldRole !== $newRole) {
            $this->revokeTenantScopedTokens($user, $tenantId);
        }

        $map = $this->getJsonSetting($tenantId, 'employee_branches_meta', []);
        $map[(string) $user->id] = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $this->putJsonSetting($tenantId, 'employee_branches_meta', $map);

        DB::table('user_branch_access')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->delete();

        if (!empty($validated['branch_id'])) {
            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'branch_id' => (int) $validated['branch_id'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $activeBranchIds = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->pluck('id');
            $now = now();
            $rows = $activeBranchIds->map(fn ($bid) => [
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'branch_id' => (int) $bid,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
            if (!empty($rows)) {
                DB::table('user_branch_access')->insert($rows);
            }
        }

        if (array_key_exists('warehouse_ids', $validated)) {
            $this->syncEmployeeWarehouseAccess($tenantId, (int) $user->id, $validated['warehouse_ids']);
        }

        $isCriticalStaff = ($oldStaffValues['role'] !== $validated['role'])
            || ($oldStaffValues['status'] !== $validated['status'] && $validated['status'] === 'inactive');

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'STAFF_UPDATED',
            "Memperbarui akun staf \"{$update['name']}\" (Peran: {$validated['role']}, Status: {$validated['status']}).",
            $isCriticalStaff ? 'critical' : 'important',
            'User',
            (int) $user->id,
            $oldStaffValues,
            [
                'name' => $update['name'],
                'role' => $validated['role'],
                'status' => $validated['status'],
            ],
            !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );

        return ApiResponse::success($user->fresh(), 'Data karyawan berhasil diperbarui.');
    }

    /**
     * Kelola Hak Akses Gudang Karyawan
     * PUT /api/v2/saas/store-settings/employees/{id}/warehouses
     */
    public function updateEmployeeWarehouses(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $user = User::query()
            ->where('id', $id)
            ->where('role', '!=', 'super_admin')
            ->whereIn('id', $this->tenantMemberIds($tenantId))
            ->first();

        if (!$user) {
            return ApiResponse::error(
                title: 'Karyawan Tidak Ditemukan',
                message: 'Akun karyawan tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND
            );
        }

        $validated = $request->validate([
            'warehouse_ids' => ['present', 'array'],
            'warehouse_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
        ]);

        $authUser = $request->user();
        $allowedBranchIds = $authUser ? $authUser->accessibleBranchIds($tenantId) : null;
        if ($allowedBranchIds !== null) {
            foreach ($validated['warehouse_ids'] as $whId) {
                if (!$authUser->canAccessWarehouse((int) $whId, null, $tenantId)) {
                    return ApiResponse::error(
                        title: 'Akses Gudang Ditolak',
                        message: 'Anda hanya dapat memberikan akses gudang yang menjadi hak akses Anda.',
                        statusCode: Response::HTTP_FORBIDDEN,
                        errorCode: 'ERR_WAREHOUSE_FORBIDDEN'
                    );
                }
            }
        }

        $syncedIds = $this->syncEmployeeWarehouseAccess($tenantId, (int) $user->id, $validated['warehouse_ids']);

        return ApiResponse::success([
            'user_id' => (int) $user->id,
            'warehouse_ids' => $syncedIds,
        ], 'Hak akses gudang karyawan berhasil diperbarui.');
    }

    /**
     * @param array<int, int|string> $warehouseIds
     * @return array<int, int>
     */
    private function syncEmployeeWarehouseAccess(int $tenantId, int $userId, array $warehouseIds): array
    {
        $cleanIds = collect($warehouseIds)
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($tenantId, $userId, $cleanIds) {
            DB::table('user_warehouse_access')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->delete();

            if (!empty($cleanIds)) {
                $now = now();
                $rows = array_map(static fn (int $whId): array => [
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'warehouse_id' => $whId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $cleanIds);

                DB::table('user_warehouse_access')->insert($rows);
            }
        });

        return $cleanIds;
    }

    /**
     * Unggah / perbarui foto profil karyawan oleh Owner/Admin Toko
     * POST /api/v2/saas/store-settings/employees/{id}/avatar
     */
    public function uploadEmployeeAvatar(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $user = User::query()
            ->where('id', $id)
            ->where('role', '!=', 'super_admin')
            ->whereIn('id', $this->tenantMemberIds($tenantId))
            ->first();

        if (!$user) {
            return ApiResponse::error(
                title: 'Karyawan Tidak Ditemukan',
                message: 'Akun karyawan tidak ditemukan pada toko ini.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_EMPLOYEE_NOT_FOUND'
            );
        }

        $authUser = $request->user();
        if (!$this->isTenantOwnerUser($tenantId, $authUser) && $this->isTenantOwnerUser($tenantId, $user)) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Pemilik toko yang dapat mengubah foto profil akun Pemilik.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_OWNER_PROTECTED'
            );
        }

        if ($this->isUserActiveInMultipleTenants((int) $user->id)) {
            return ApiResponse::error(
                title: 'Akun Lintas Toko Dilindungi',
                message: 'Foto profil akun yang terdaftar di lebih dari satu toko hanya dapat diubah melalui Profil Saya.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_MULTI_TENANT_USER_PROTECTED'
            );
        }

        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        $oldPath = $user->avatar_path;
        $newPath = $request->file('avatar')->store("users/{$user->id}/avatar", 'public');

        $user->avatar_path = $newPath;
        $user->save();

        if ($oldPath && $oldPath !== $newPath && !str_starts_with((string) $oldPath, 'http')) {
            Storage::disk('public')->delete((string) $oldPath);
        }

        return ApiResponse::success([
            'id' => $user->id,
            'avatar_url' => $user->resolveAvatarUrl($request->getBaseUrl()),
        ], 'Foto profil karyawan berhasil diperbarui.');
    }

    /**
     * Reset password akun karyawan secara langsung oleh Owner/Admin Toko + cabut sesi login lama
     * POST /api/v2/saas/store-settings/employees/{id}/reset-password
     */
    public function resetEmployeePassword(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $user = User::query()
            ->where('id', $id)
            ->where('role', '!=', 'super_admin')
            ->whereIn('id', $this->tenantMemberIds($tenantId))
            ->first();

        if (!$user) {
            return ApiResponse::error(
                title: 'Karyawan Tidak Ditemukan',
                message: 'Akun karyawan tidak ditemukan pada toko ini.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_EMPLOYEE_NOT_FOUND'
            );
        }

        $authUser = $request->user();
        if (!$this->isTenantOwnerUser($tenantId, $authUser) && $this->isTenantOwnerUser($tenantId, $user)) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Pemilik toko yang dapat mereset kata sandi akun Pemilik.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_OWNER_PROTECTED'
            );
        }

        $allowedBranchIds = $authUser ? $authUser->accessibleBranchIds($tenantId) : null;
        if ($allowedBranchIds !== null) {
            $employeeBranchMap = $this->getJsonSetting($tenantId, 'employee_branches_meta', []);
            $targetEmpBranch = isset($employeeBranchMap[(string) $user->id]) ? (int) $employeeBranchMap[(string) $user->id] : 0;
            if ($targetEmpBranch <= 0 || !in_array($targetEmpBranch, $allowedBranchIds, true)) {
                return ApiResponse::error(
                    title: 'Akses Cabang Ditolak',
                    message: 'Admin cabang tidak dapat mereset kata sandi karyawan dari cabang lain.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_BRANCH_FORBIDDEN'
                );
            }
        }

        if ($this->isUserActiveInMultipleTenants((int) $user->id)) {
            return ApiResponse::error(
                title: 'Akun Lintas Toko Dilindungi',
                message: 'Akun ini terdaftar aktif di lebih dari satu toko. Reset kata sandi hanya dapat dilakukan oleh pemilik akun.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_MULTI_TENANT_USER_PROTECTED'
            );
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Cabut token sesi aktif karyawan pada toko terkait
        $revokedTokensCount = $this->revokeTenantScopedTokens($user, $tenantId);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'STAFF_PASSWORD_RESET',
            "Mereset kata sandi karyawan \"{$user->name}\" ({$user->email}) dan mencabut {$revokedTokensCount} sesi aktif.",
            'critical',
            'User',
            (int) $user->id,
            [],
            ['revoked_tokens_count' => $revokedTokensCount]
        );

        return ApiResponse::success([
            'id' => $user->id,
            'name' => $user->name,
            'revoked_tokens_count' => $revokedTokensCount,
        ], "Kata sandi \"{$user->name}\" berhasil direset dan sesi login lamanya telah dicabut.");
    }

    public function updateShiftSettings(Request $request): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'require_open_shift' => ['required', 'boolean'],
            'default_opening_cash' => ['required', 'integer', 'min:0'],
            'variance_tolerance' => ['required', 'integer', 'min:0'],
            'blind_close' => ['required', 'boolean'],
            'require_variance_note' => ['required', 'boolean'],
            'shifts' => ['required', 'array', 'min:1'],
            'shifts.*.name' => ['required', 'string', 'max:80'],
            'shifts.*.start_time' => ['required', 'string', 'max:10'],
            'shifts.*.end_time' => ['required', 'string', 'max:10'],
        ]);

        $oldShift = $this->getJsonSetting($tenantId, 'store_shift_settings', [
            'require_open_shift' => true,
            'default_opening_cash' => 200000,
            'variance_tolerance' => 5000,
            'blind_close' => false,
        ]);

        $this->putJsonSetting($tenantId, 'store_shift_settings', $validated);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'SHIFT_POLICY_UPDATED',
            'Memperbarui aturan kebijakan shift kasir & batas toleransi selisih kas.',
            'important',
            'StoreShiftSetting',
            $tenantId,
            [
                'require_open_shift' => (bool) ($oldShift['require_open_shift'] ?? true),
                'default_opening_cash' => (int) ($oldShift['default_opening_cash'] ?? 200000),
                'variance_tolerance' => (int) ($oldShift['variance_tolerance'] ?? 5000),
                'blind_close' => (bool) ($oldShift['blind_close'] ?? false),
            ],
            [
                'require_open_shift' => (bool) $validated['require_open_shift'],
                'default_opening_cash' => (int) $validated['default_opening_cash'],
                'variance_tolerance' => (int) $validated['variance_tolerance'],
                'blind_close' => (bool) $validated['blind_close'],
            ]
        );

        return ApiResponse::success($validated, 'Pengaturan shift kasir berhasil disimpan.');
    }

    public function updatePosSettings(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);

        if (!$entitlementService->hasFeature($tenantId, 'pos.cashier_checkout')) {
            return ApiResponse::error(
                title: 'Langganan Tidak Aktif',
                message: 'Pengaturan operasional kasir tidak dapat diubah karena status langganan tidak aktif.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_SUBSCRIPTION_INACTIVE'
            );
        }

        $validated = $request->validate([
            'enable_table_management' => ['sometimes', 'boolean'],
            'enable_dine_in_takeaway' => ['sometimes', 'boolean'],
            'enable_kitchen_orders' => ['sometimes', 'boolean'],
            'enable_fnb_mode' => ['sometimes', 'boolean'],
            'enable_multi_unit' => ['required', 'boolean'],
            'recipient_mode' => ['required', 'string', 'in:off,optional,required'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
        ]);

        if (!empty($validated['enable_multi_unit']) && !$entitlementService->hasFeature($tenantId, 'catalog.multi_unit')) {
            return ApiResponse::error(
                title: 'Fitur Tidak Termasuk dalam Paket',
                message: 'Fitur multi-satuan tidak tersedia pada paket langganan Anda.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FEATURE_NOT_ENTITLED'
            );
        }

        $oldPos = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);

        $hasLegacyFnb = array_key_exists('enable_fnb_mode', $validated);
        $enableTableManagement = array_key_exists('enable_table_management', $validated)
            ? (bool) $validated['enable_table_management']
            : ($hasLegacyFnb ? (bool) $validated['enable_fnb_mode'] : $oldPos['enable_table_management']);
        $enableDineInTakeaway = array_key_exists('enable_dine_in_takeaway', $validated)
            ? (bool) $validated['enable_dine_in_takeaway']
            : ($hasLegacyFnb ? (bool) $validated['enable_fnb_mode'] : $oldPos['enable_dine_in_takeaway']);
        $enableKitchenOrders = array_key_exists('enable_kitchen_orders', $validated)
            ? (bool) $validated['enable_kitchen_orders']
            : $oldPos['enable_kitchen_orders'];

        $nextPos = [
            'enable_table_management' => $enableTableManagement,
            'enable_dine_in_takeaway' => $enableDineInTakeaway,
            'enable_kitchen_orders' => $enableKitchenOrders,
            'enable_multi_unit' => (bool) $validated['enable_multi_unit'],
            'recipient_mode' => (string) $validated['recipient_mode'],
            'allow_negative_stock' => array_key_exists('allow_negative_stock', $validated)
                ? (bool) $validated['allow_negative_stock']
                : $oldPos['allow_negative_stock'],
            'enable_fnb_mode' => $enableTableManagement || $enableDineInTakeaway,
        ];

        $this->putJsonSetting($tenantId, 'store_pos_settings', $nextPos);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'POS_POLICY_UPDATED',
            'Memperbarui pengaturan operasional kasir (meja, dine-in/takeaway, dapur, multi-satuan, penerima barang, stok minus).',
            'important',
            'StorePosSetting',
            $tenantId,
            $oldPos,
            $nextPos
        );

        return ApiResponse::success($nextPos, 'Pengaturan operasional kasir berhasil disimpan.');
    }

    public function updatePaymentMethodStatus(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $method = DB::table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$method) {
            return ApiResponse::error(
                title: 'Metode Pembayaran Tidak Ditemukan',
                message: 'Metode pembayaran tidak ditemukan pada toko ini.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PAYMENT_METHOD_NOT_FOUND'
            );
        }

        $nextActive = (bool) $validated['is_active'];
        $wasActive = (bool) $method->is_active;

        if (!$nextActive && $wasActive) {
            $activeCount = DB::table('payment_methods')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->count();

            if ($activeCount <= 1) {
                return ApiResponse::error(
                    title: 'Minimal Satu Metode Aktif',
                    message: 'Minimal satu metode pembayaran harus tetap aktif agar kasir dapat menerima pembayaran.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_LAST_PAYMENT_METHOD'
                );
            }
        }

        DB::table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update([
                'is_active' => $nextActive,
                'updated_at' => now(),
            ]);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'settings',
            'PAYMENT_METHOD_STATUS_UPDATED',
            ($nextActive ? 'Mengaktifkan' : 'Menonaktifkan') . " metode pembayaran \"{$method->name}\".",
            'important',
            'PaymentMethod',
            $id,
            ['is_active' => $wasActive],
            ['is_active' => $nextActive]
        );

        $updated = DB::table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first(['id', 'code', 'name', 'type', 'is_cash', 'is_active', 'sort_order']);

        return ApiResponse::success([
            'id' => (int) $updated->id,
            'code' => (string) $updated->code,
            'name' => (string) $updated->name,
            'type' => (string) $updated->type,
            'is_cash' => (bool) $updated->is_cash,
            'is_active' => (bool) $updated->is_active,
            'sort_order' => (int) $updated->sort_order,
        ], 'Status metode pembayaran berhasil diperbarui.');
    }

    public function updateTaxSettings(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if (!$this->isAdminRole($request)) {
            return $this->forbidNonAdmin();
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'tax_enabled' => ['required', 'boolean'],
            'tax_name' => ['required', 'string', 'max:50'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_inclusive' => ['required', 'boolean'],
            'rounding_mode' => ['required', 'integer', 'in:0,100,500,1000'],
            'rounding_label' => ['nullable', 'string', 'max:60'],
            'rounding_direction' => ['nullable', 'in:nearest,ceil'],
        ]);

        if ((int) $validated['rounding_mode'] > 0 && !$entitlementService->hasFeature($tenantId, 'tax.cash_rounding')) {
            return ApiResponse::error(
                title: 'Fitur Pembulatan Kasir Tidak Tersedia',
                message: 'Mengaktifkan pembulatan pembayaran memerlukan fitur Cash Rounding pada paket Anda.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['tax.cash_rounding']]
            );
        }

        $validated['rounding_label'] = !empty($validated['rounding_label'])
            ? trim($validated['rounding_label'])
            : 'Pembulatan Kasir';
        $validated['rounding_direction'] = $validated['rounding_direction'] ?? 'nearest';

        $oldTax = $this->getJsonSetting($tenantId, 'store_tax_settings', [
            'tax_enabled' => false,
            'tax_name' => 'PPN',
            'tax_rate' => 0,
            'tax_inclusive' => false,
            'rounding_mode' => 0,
        ]);

        $this->putJsonSetting($tenantId, 'store_tax_settings', $validated);

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'tax',
            'TAX_POLICY_UPDATED',
            "Memperbarui konfigurasi {$validated['tax_name']} ({$validated['tax_rate']}%) dan pembulatan kasir.",
            'critical',
            'StoreTaxSetting',
            $tenantId,
            [
                'tax_enabled' => (bool) ($oldTax['tax_enabled'] ?? false),
                'tax_name' => $oldTax['tax_name'] ?? 'PPN',
                'tax_rate' => (float) ($oldTax['tax_rate'] ?? 0),
                'tax_inclusive' => (bool) ($oldTax['tax_inclusive'] ?? false),
                'rounding_mode' => (int) ($oldTax['rounding_mode'] ?? 0),
            ],
            [
                'tax_enabled' => (bool) $validated['tax_enabled'],
                'tax_name' => $validated['tax_name'],
                'tax_rate' => (float) $validated['tax_rate'],
                'tax_inclusive' => (bool) $validated['tax_inclusive'],
                'rounding_mode' => (int) $validated['rounding_mode'],
            ]
        );

        if (Schema::hasTable('tax_rates')) {
            DB::table('tax_rates')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->update([
                    'name' => trim($validated['tax_name']),
                    'rate' => $validated['tax_enabled'] ? (float) $validated['tax_rate'] : 0,
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('tax_rules')) {
            DB::table('tax_rules')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->update([
                    'is_inclusive' => (bool) $validated['tax_inclusive'],
                    'updated_at' => now(),
                ]);
        }

        return ApiResponse::success($validated, 'Pengaturan pajak & pembulatan berhasil disimpan.');
    }

    public function showLogo(int $tenantId, TenantEntitlementService $entitlementService)
    {
        if (!$entitlementService->hasFeature($tenantId, 'store.logo')) {
            abort(403, 'Fitur Logo Toko Kustom tidak aktif untuk toko ini.');
        }

        $tenant = DB::table('tenants')->where('id', $tenantId)->first(['logo']);
        if (!$tenant || empty($tenant->logo)) {
            abort(404, 'Logo toko tidak ditemukan.');
        }

        if (!Storage::disk('public')->exists($tenant->logo)) {
            abort(404, 'File logo tidak ditemukan.');
        }

        return response()->file(Storage::disk('public')->path($tenant->logo), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
