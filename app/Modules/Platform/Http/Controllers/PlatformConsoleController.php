<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PlatformConsoleController extends Controller
{
    private function ensurePlatformRoles(Request $request, array $allowedRoles): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || !in_array($user->role, $allowedRoles, true)) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Peran Anda tidak memiliki izin untuk mengakses fitur Platform Console ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_PLATFORM_ROLE_FORBIDDEN'
            );
        }

        return null;
    }

    private function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || $user->role !== 'super_admin') {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Super Admin Platform yang dapat mengakses endpoint ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        return null;
    }

    private function recordPlatformActivity(Request $request, string $action, string $description, ?string $subjectType = null, ?int $subjectId = null, array $properties = []): void
    {
        $targetTenantId = ($subjectType === 'Tenant' && $subjectId)
            ? $subjectId
            : (int) ($properties['tenant_id'] ?? 0);

        TenantAuditLogger::logPlatform(
            request: $request,
            tenantId: $targetTenantId,
            action: $action,
            description: $description,
            severity: 'important',
            subjectType: $subjectType,
            subjectId: $subjectId,
            extraProps: $properties
        );
    }

    public function logSupportImpersonation(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: "Tenant dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $reasonText = trim((string) ($validated['reason'] ?? ''));

        TenantAuditLogger::logPlatform(
            $request,
            $id,
            'SUPPORT_IMPERSONATION_STARTED',
            "Sesi Bantuan Teknis SalamPOS dibuka oleh {$request->user()->name} untuk pengecekan / pendampingan sistem toko \"{$tenant->name}\"."
                . ($reasonText !== '' ? " Keperluan: {$reasonText}." : ''),
            'normal',
            'Tenant',
            $id,
            ['support_mode' => true, 'reason' => $reasonText !== '' ? $reasonText : null]
        );

        return ApiResponse::success(['logged' => true], 'Sesi bantuan teknis tercatat pada log audit.');
    }

    public function overview(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        $platformDb = DB::connection('platform');
        $operationalDb = DB::connection('operational');

        $totalTenants = $platformDb->table('tenants')->whereNull('deleted_at')->count();
        $activeTenants = $platformDb->table('tenants')->whereNull('deleted_at')->where('status', 'active')->count();
        $suspendedTenants = $platformDb->table('tenants')->whereNull('deleted_at')->where('status', 'suspended')->count();
        $trialTenants = $platformDb->table('tenant_subscriptions')->where('status', 'trial')->distinct('tenant_id')->count('tenant_id');
        $totalUsers = $operationalDb->table('users')->count();
        $totalTransactions = $operationalDb->table('sales')->count();
        $totalGmv = (float) $operationalDb->table('sales')->sum('grand_total');

        $estimatedMrr = (float) $platformDb->table('tenant_subscriptions as ts')
            ->join('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->where('ts.status', 'active')
            ->sum(DB::raw("CASE WHEN ts.billing_cycle = 'yearly' THEN sp.price_yearly / 12 ELSE sp.price_monthly END"));

        $tenantsWithProducts = $operationalDb->table('products')->distinct('tenant_id')->count('tenant_id');
        $tenantsWithSales = $operationalDb->table('sales')->distinct('tenant_id')->count('tenant_id');
        $tenantsWithBranches = $operationalDb->table('branches')->distinct('tenant_id')->count('tenant_id');

        $planDistribution = $platformDb->table('subscription_plans as sp')
            ->leftJoin('tenant_subscriptions as ts', 'ts.subscription_plan_id', '=', 'sp.id')
            ->select('sp.id', 'sp.code', 'sp.name', DB::raw('COUNT(ts.id) as tenants_count'))
            ->groupBy('sp.id', 'sp.code', 'sp.name')
            ->get();

        $recentTenants = $platformDb->table('tenants as t')
            ->whereNull('t.deleted_at')
            ->select(
                't.id',
                't.name',
                't.slug',
                't.tenant_code as business_code',
                't.owner_email as email',
                't.owner_phone as phone',
                't.status',
                't.created_at',
                't.owner_name'
            )
            ->orderByDesc('t.id')
            ->limit(5)
            ->get();

        return ApiResponse::success([
            'total_tenants' => $totalTenants,
            'active_tenants' => $activeTenants,
            'trial_tenants' => $trialTenants,
            'suspended_tenants' => $suspendedTenants,
            'total_users' => $totalUsers,
            'total_transactions' => $totalTransactions,
            'total_gmv' => $totalGmv,
            'estimated_mrr' => $estimatedMrr,
            'retention_rate' => $totalTenants > 0 ? round(($activeTenants / $totalTenants) * 100, 1) : 100,
            'onboarding_funnel' => [
                'registered' => $totalTenants,
                'branch_setup' => $tenantsWithBranches,
                'catalog_ready' => $tenantsWithProducts,
                'transacting' => $tenantsWithSales,
            ],
            'plan_distribution' => $planDistribution,
            'recent_tenants' => $recentTenants,
        ], 'Ringkasan Platform SalamPOS.');
    }

    public function tenants(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = DB::table('tenants as t')
            ->leftJoin('users as u', 'u.id', '=', 't.owner_user_id')
            ->select(
                't.id',
                't.name',
                't.slug',
                't.business_code',
                't.email',
                't.phone',
                't.address',
                't.status',
                't.created_at',
                't.owner_user_id',
                'u.name as owner_name',
                'u.email as owner_email',
                'u.phone as owner_phone'
            )
            ->orderByDesc('t.id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('t.name', 'like', "%{$search}%")
                    ->orWhere('t.email', 'like', "%{$search}%")
                    ->orWhere('t.business_code', 'like', "%{$search}%")
                    ->orWhere('u.name', 'like', "%{$search}%")
                    ->orWhere('u.email', 'like', "%{$search}%");
            });
        }

        $tenants = $query->limit(100)->get()->map(function ($t) {
            $sub = DB::table('tenant_subscriptions as ts')
                ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
                ->where('ts.tenant_id', $t->id)
                ->orderByDesc('ts.id')
                ->select('ts.status as sub_status', 'ts.end_date', 'ts.billing_cycle', 'sp.name as plan_name', 'sp.price_monthly', 'sp.price_yearly')
                ->first();

            $effectiveStatus = $t->status === 'suspended'
                ? 'suspended'
                : ($sub?->sub_status ?? $t->status);

            $mrr = 0.0;
            if ($sub && $effectiveStatus === 'active') {
                $mrr = $sub->billing_cycle === 'yearly'
                    ? (float) $sub->price_yearly / 12
                    : (float) $sub->price_monthly;
            }

            return [
                'id' => (int) $t->id,
                'slug' => $t->slug,
                'name' => $t->name,
                'business_code' => $t->business_code ?: 'SLM-' . str_pad((string) $t->id, 4, '0', STR_PAD_LEFT),
                'business_type' => 'Retail / UMKM',
                'owner_name' => $t->owner_name ?: 'Pemilik Toko',
                'owner_email' => $t->owner_email ?: ($t->email ?: '-'),
                'owner_phone' => $t->owner_phone ?: ($t->phone ?: '-'),
                'status' => $effectiveStatus,
                'tenant_status' => $t->status,
                'current_plan' => $sub?->plan_name ?: 'Standar / Belum Berlangganan',
                'branches_count' => DB::table('branches')->where('tenant_id', $t->id)->count(),
                'active_cashiers_count' => DB::table('tenant_users')->where('tenant_id', $t->id)->where('membership_status', 'active')->count(),
                'sales_count' => DB::table('sales')->where('tenant_id', $t->id)->count(),
                'created_at' => $t->created_at,
                'subscription_expires_at' => $sub?->end_date ?: null,
                'mrr_amount' => $mrr,
            ];
        });

        if ($status !== '' && $status !== 'all') {
            $tenants = $tenants->filter(fn ($item) => $item['status'] === $status)->values();
        }

        return ApiResponse::success($tenants, 'Daftar tenant platform.');
    }

    public function toggleTenantStatus(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: "Tenant dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $newStatus = $tenant->status === 'active' ? 'suspended' : 'active';
        DB::table('tenants')->where('id', $id)->update([
            'status' => $newStatus,
            'updated_at' => now(),
        ]);

        // Cabut seluruh token Sanctum pengguna tenant saat disuspend agar sesi aktif langsung terputus (BF-SAAS-004)
        if ($newStatus === 'suspended') {
            $tenantUserIds = DB::table('tenant_users')
                ->where('tenant_id', $id)
                ->pluck('user_id')
                ->all();
            if (!empty($tenantUserIds)) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', \App\Models\User::class)
                    ->whereIn('tokenable_id', $tenantUserIds)
                    ->delete();
            }
        }

        $this->recordPlatformActivity(
            $request,
            $newStatus === 'suspended' ? 'TENANT_SUSPENDED' : 'TENANT_ACTIVATED',
            "Mengubah status tenant \"{$tenant->name}\" ({$tenant->business_code}) menjadi {$newStatus}.",
            'Tenant',
            $id,
            ['old_status' => $tenant->status, 'new_status' => $newStatus]
        );

        return ApiResponse::success([
            'id' => $id,
            'status' => $newStatus,
        ], "Status tenant berhasil diubah menjadi {$newStatus}.");
    }

    public function resetTenantOwnerPassword(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: "Tenant dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $owner = $tenant->owner_user_id
            ? DB::table('users')->where('id', $tenant->owner_user_id)->first()
            : null;

        if (!$owner) {
            return ApiResponse::error(
                title: 'Pemilik Tenant Tidak Ditemukan',
                message: 'Akun pemilik untuk tenant ini tidak ditemukan di database.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_OWNER_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'new_password' => ['nullable', 'string', 'min:8', 'max:64'],
        ]);

        $plainPassword = $validated['new_password'] ?? ('Slm!' . Str::random(8));

        DB::table('users')->where('id', $owner->id)->update([
            'password' => Hash::make($plainPassword),
            'updated_at' => now(),
        ]);

        // Cabut seluruh sesi/token aktif pemilik tenant agar token lama tidak dapat disalahgunakan
        DB::table('personal_access_tokens')
            ->where('tokenable_type', \App\Models\User::class)
            ->where('tokenable_id', $owner->id)
            ->delete();

        $this->recordPlatformActivity(
            $request,
            'TENANT_PASSWORD_RESET',
            "Mereset kata sandi pemilik toko \"{$tenant->name}\" ({$owner->email}).",
            'User',
            (int) $owner->id,
            ['tenant_id' => $id]
        );

        return ApiResponse::success([
            'tenant_id' => $id,
            'owner_email' => $owner->email,
            'temporary_password' => $plainPassword,
        ], 'Kata sandi pemilik tenant berhasil direset.');
    }

    public function modules(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $entitlementService->ensureCanonicalModules();
        $modules = DB::table('modules')->where('is_active', true)->orderBy('id')->get();
        return ApiResponse::success($modules, 'Daftar modul kanonikal SalamPOS.');
    }

    public function plans(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance'])) {
            return $err;
        }

        $entitlementService->ensureCanonicalModules();
        $allModules = DB::table('modules')->where('is_active', true)->orderBy('id')->get()->keyBy('id');

        $plans = DB::table('subscription_plans')->orderBy('price_monthly')->get()->map(function ($plan) use ($allModules) {
            $entitlements = DB::table('plan_entitlements')
                ->where('subscription_plan_id', $plan->id)
                ->pluck('entitlement_value', 'entitlement_key');

            $subscribersCount = DB::table('tenant_subscriptions')
                ->where('subscription_plan_id', $plan->id)
                ->count();

            $moduleIds = DB::table('plan_modules')
                ->where('subscription_plan_id', $plan->id)
                ->pluck('module_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            // Jika paket lama belum punya plan_modules, default semua modul aktif
            if (empty($moduleIds)) {
                $moduleIds = $allModules->keys()->map(fn ($id) => (int) $id)->all();
            }

            $moduleNames = collect($moduleIds)
                ->map(fn ($id) => $allModules[$id]->name ?? null)
                ->filter()
                ->values()
                ->all();

            $featuresRaw = $entitlements['features'] ?? null;
            $features = $featuresRaw ? json_decode($featuresRaw, true) : null;
            if (!is_array($features) || empty($features)) {
                $features = $moduleNames;
            }

            $priceMonthly = (float) $plan->price_monthly;
            $priceYearly = (float) $plan->price_yearly;
            $rawTiers = isset($entitlements['billing_tiers']) ? json_decode($entitlements['billing_tiers'], true) : null;
            $billingTiers = $this->normalizeBillingTiers($priceMonthly, $priceYearly, is_array($rawTiers) ? $rawTiers : null);

            return [
                'id' => (int) $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description ?: '',
                'price_monthly' => $priceMonthly,
                'price_yearly' => $priceYearly,
                'is_active' => (bool) $plan->is_active,
                'max_branches' => (int) ($entitlements['max_branches'] ?? 1),
                'max_warehouses' => (int) ($entitlements['max_warehouses'] ?? max(1, (int) ($entitlements['max_branches'] ?? 1))),
                'max_cashiers' => (int) ($entitlements['max_cashiers'] ?? 2),
                'max_products' => (int) ($entitlements['max_products'] ?? 0),
                'trial_days' => (int) ($entitlements['trial_days'] ?? 14),
                'grace_period_days' => (int) ($entitlements['grace_period_days'] ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS),
                'billing_tiers' => $billingTiers,
                'module_ids' => $moduleIds,
                'module_names' => $moduleNames,
                'features' => $features,
                'subscribers_count' => $subscribersCount,
            ];
        });

        return ApiResponse::success($plans, 'Daftar paket langganan platform.');
    }

    private function normalizeBillingTiers(float $priceMonthly, float $priceYearly, ?array $rawTiers): array
    {
        $monthlyFinal = round($priceMonthly);
        $yearlyNormal = round($priceMonthly * 12);
        $yearlyFinal = $priceYearly > 0 ? round($priceYearly) : $yearlyNormal;

        return [
            [
                'months' => 1,
                'label' => 'Bulanan (1 Bulan)',
                'discount_type' => 'fixed_price',
                'discount_value' => $monthlyFinal,
                'is_active' => true,
                'normal_price' => $monthlyFinal,
                'final_price' => $monthlyFinal,
                'savings_amount' => 0,
                'savings_percent' => 0,
            ],
            [
                'months' => 12,
                'label' => 'Tahunan (12 Bulan)',
                'discount_type' => 'fixed_price',
                'discount_value' => $yearlyFinal,
                'is_active' => true,
                'normal_price' => $yearlyNormal,
                'final_price' => $yearlyFinal,
                'savings_amount' => 0,
                'savings_percent' => 0,
            ],
        ];
    }

    private function encodeCompactTiers(array $tiers): string
    {
        $compact = array_values(array_map(fn ($t) => [
            (int) $t['months'],
            $t['discount_type'] === 'fixed_price' ? 'f' : 'p',
            $t['discount_value'],
            !empty($t['is_active']) ? 1 : 0,
        ], array_filter($tiers, fn ($t) => (int) $t['months'] > 1)));

        return json_encode($compact);
    }

    public function storePlan(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['nullable', 'numeric', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_warehouses' => ['nullable', 'integer', 'min:0'],
            'max_cashiers' => ['required', 'integer', 'min:1'],
            'max_products' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'grace_period_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'billing_tiers' => ['nullable', 'array'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => ['integer'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $platformDb = DB::connection('platform');
        if ($platformDb->table('subscription_plans')->where('code', $code)->exists()) {
            return ApiResponse::error(
                title: 'Kode Paket Sudah Ada',
                message: "Kode paket {$code} sudah terdaftar.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DUPLICATE_PLAN_CODE'
            );
        }

        $tiers = $this->normalizeBillingTiers(
            (float) $validated['price_monthly'],
            (float) ($validated['price_yearly'] ?? ($validated['price_monthly'] * 10)),
            $validated['billing_tiers'] ?? null
        );
        $yearlyTier = collect($tiers)->firstWhere('months', 12);
        $computedYearly = $validated['price_yearly'] ?? ($yearlyTier['final_price'] ?? ($validated['price_monthly'] * 10));

        $limits = [
            'max_branches' => (int) $validated['max_branches'],
            'max_warehouses' => (int) ($validated['max_warehouses'] ?? $validated['max_branches']),
            'max_cashiers' => (int) $validated['max_cashiers'],
            'max_products' => (int) ($validated['max_products'] ?? 0),
            'trial_days' => (int) ($validated['trial_days'] ?? 14),
            'grace_period_days' => (int) ($validated['grace_period_days'] ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS),
            'billing_tiers' => $tiers,
            'features' => !empty($validated['features']) ? array_values($validated['features']) : [],
        ];

        $planId = $platformDb->table('subscription_plans')->insertGetId([
            'code' => $code,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'price_monthly' => $validated['price_monthly'],
            'price_yearly' => $computedYearly,
            'limits' => json_encode($limits),
            'is_active' => $validated['is_active'] ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->recordPlatformActivity(
            $request,
            'PLAN_CREATED',
            "Membuat paket langganan baru \"{$validated['name']}\" ({$code}).",
            'SubscriptionPlan',
            $planId
        );

        return ApiResponse::success(['id' => $planId], 'Paket langganan berhasil dibuat.', Response::HTTP_CREATED);
    }

    public function updatePlan(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $plan = DB::table('subscription_plans')->where('id', $id)->first();
        if (!$plan) {
            return ApiResponse::error(
                title: 'Paket Tidak Ditemukan',
                message: "Paket dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PLAN_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['nullable', 'numeric', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_warehouses' => ['nullable', 'integer', 'min:0'],
            'max_cashiers' => ['required', 'integer', 'min:1'],
            'max_products' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'grace_period_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'billing_tiers' => ['nullable', 'array'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => ['integer'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tiers = null;
        $computedYearly = $validated['price_yearly'] ?? $plan->price_yearly;
        if (array_key_exists('billing_tiers', $validated) && is_array($validated['billing_tiers'])) {
            $tiers = $this->normalizeBillingTiers((float) $validated['price_monthly'], (float) $computedYearly, $validated['billing_tiers']);
            $yearlyTier = collect($tiers)->firstWhere('months', 12);
            if ($yearlyTier) {
                $computedYearly = $yearlyTier['final_price'];
            }
        }

        DB::table('subscription_plans')->where('id', $id)->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? $plan->description,
            'price_monthly' => $validated['price_monthly'],
            'price_yearly' => $computedYearly,
            'is_active' => $validated['is_active'] ?? $plan->is_active,
            'updated_at' => now(),
        ]);

        $this->upsertEntitlement($id, 'max_branches', (string) $validated['max_branches']);
        if (array_key_exists('max_warehouses', $validated)) {
            $this->upsertEntitlement($id, 'max_warehouses', (string) ($validated['max_warehouses'] ?? $validated['max_branches']));
        }
        $this->upsertEntitlement($id, 'max_cashiers', (string) $validated['max_cashiers']);
        if (array_key_exists('max_products', $validated)) {
            $this->upsertEntitlement($id, 'max_products', (string) ($validated['max_products'] ?? 0));
        }
        if (array_key_exists('trial_days', $validated)) {
            $this->upsertEntitlement($id, 'trial_days', (string) ($validated['trial_days'] ?? 14));
        }
        if (array_key_exists('grace_period_days', $validated)) {
            $this->upsertEntitlement($id, 'grace_period_days', (string) ($validated['grace_period_days'] ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS));
        }
        if ($tiers !== null) {
            $this->upsertEntitlement($id, 'billing_tiers', $this->encodeCompactTiers($tiers));
        }
        if (array_key_exists('features', $validated) && is_array($validated['features'])) {
            $this->upsertEntitlement($id, 'features', json_encode(array_values($validated['features'])));
        }
        if (array_key_exists('module_ids', $validated) && is_array($validated['module_ids'])) {
            $this->syncPlanModules($id, $validated['module_ids']);
        }

        $this->recordPlatformActivity(
            $request,
            'PLAN_UPDATED',
            "Memperbarui parameter paket \"{$validated['name']}\" (Rp " . number_format((float) $validated['price_monthly'], 0, ',', '.') . '/bln).',
            'SubscriptionPlan',
            $id
        );

        return ApiResponse::success(['id' => $id], 'Parameter paket berhasil diperbarui.');
    }

    private function syncPlanModules(int $planId, array $moduleIds): void
    {
        $validIds = DB::table('modules')->whereIn('id', $moduleIds)->pluck('id')->all();
        DB::table('plan_modules')->where('subscription_plan_id', $planId)->delete();
        $now = now();
        foreach ($validIds as $modId) {
            DB::table('plan_modules')->insert([
                'subscription_plan_id' => $planId,
                'module_id' => $modId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function upsertEntitlement(int $planId, string $key, string $value): void
    {
        $exists = DB::table('plan_entitlements')
            ->where('subscription_plan_id', $planId)
            ->where('entitlement_key', $key)
            ->exists();

        if ($exists) {
            DB::table('plan_entitlements')
                ->where('subscription_plan_id', $planId)
                ->where('entitlement_key', $key)
                ->update(['entitlement_value' => $value, 'updated_at' => now()]);
        } else {
            DB::table('plan_entitlements')->insert([
                'subscription_plan_id' => $planId,
                'entitlement_key' => $key,
                'entitlement_value' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function billing(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance'])) {
            return $err;
        }

        $subscriptions = DB::connection('platform')->table('tenant_subscriptions as ts')
            ->join('tenants as t', 't.id', '=', 'ts.tenant_id')
            ->join('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->select(
                'ts.id',
                'ts.tenant_id',
                't.name as tenant_name',
                't.tenant_code',
                'sp.id as plan_id',
                'sp.name as plan_name',
                'sp.price_monthly',
                'sp.price_yearly',
                'ts.billing_cycle',
                'ts.status',
                'ts.starts_at',
                'ts.ends_at',
                'ts.updated_at'
            )
            ->orderByDesc('ts.id')
            ->get()
            ->map(function ($row) {
                $amount = $row->billing_cycle === 'yearly'
                    ? (float) $row->price_yearly
                    : (float) $row->price_monthly;

                return [
                    'id' => (int) $row->id,
                    'invoice_number' => 'SUB-' . str_pad((string) $row->id, 5, '0', STR_PAD_LEFT),
                    'tenant_id' => (int) $row->tenant_id,
                    'tenant_name' => $row->tenant_name,
                    'business_code' => $row->tenant_code,
                    'tenant_code' => $row->tenant_code,
                    'plan_id' => (int) $row->plan_id,
                    'plan_name' => $row->plan_name . ' (' . ($row->billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan') . ')',
                    'billing_cycle' => $row->billing_cycle,
                    'amount' => $amount,
                    'status' => $row->status,
                    'start_date' => $row->starts_at,
                    'due_date' => $row->ends_at,
                ];
            });

        return ApiResponse::success($subscriptions, 'Daftar langganan & tagihan tenant.');
    }

    public function confirmBilling(Request $request, int $subscriptionId): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance'])) {
            return $err;
        }

        $platformDb = DB::connection('platform');
        $sub = $platformDb->table('tenant_subscriptions')->where('id', $subscriptionId)->first();
        if (!$sub) {
            return ApiResponse::error(
                title: 'Langganan Tidak Ditemukan',
                message: "Data langganan ID {$subscriptionId} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_SUBSCRIPTION_NOT_FOUND'
            );
        }

        $newEndDate = $sub->billing_cycle === 'yearly'
            ? now()->addYear()
            : now()->addMonth();

        $platformDb->table('tenant_subscriptions')->where('id', $subscriptionId)->update([
            'status' => 'active',
            'ends_at' => $newEndDate,
            'updated_at' => now(),
        ]);

        $platformDb->table('tenants')->where('id', $sub->tenant_id)->update([
            'status' => 'active',
            'updated_at' => now(),
        ]);

        TenantEntitlementService::forgetCache((int) $sub->tenant_id);

        $tenant = $platformDb->table('tenants')->where('id', $sub->tenant_id)->first();
        $this->recordPlatformActivity(
            $request,
            'SUBSCRIPTION_PAYMENT_VERIFIED',
            "Memverifikasi & mengaktifkan langganan SUB-{$subscriptionId} untuk tenant \"{$tenant?->name}\" hingga {$newEndDate->format('Y-m-d')}.",
            'TenantSubscription',
            $subscriptionId,
            ['tenant_id' => (int) $sub->tenant_id]
        );

        return ApiResponse::success([
            'id' => $subscriptionId,
            'status' => 'active',
            'end_date' => $newEndDate->toDateTimeString(),
            'ends_at' => $newEndDate->toDateTimeString(),
        ], 'Pembayaran berhasil dikonfirmasi dan langganan diaktifkan.');
    }

    public function announcements(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $raw = DB::connection('platform')
            ->table('platform_settings')
            ->where('setting_key', 'platform_announcements')
            ->value('setting_value');

        $items = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($items)) {
            $items = [];
        }

        $rows = collect($items)
            ->sortByDesc('id')
            ->take(50)
            ->values()
            ->map(fn ($r) => [
                'id' => (int) ($r['id'] ?? 0),
                'title' => (string) ($r['title'] ?? ''),
                'message' => (string) ($r['message'] ?? ''),
                'level' => in_array($r['level'] ?? 'info', ['info', 'warning', 'urgent'], true) ? $r['level'] : 'info',
                'is_active' => (bool) ($r['is_active'] ?? true),
                'created_at' => $r['created_at'] ?? null,
            ]);

        return ApiResponse::success($rows, 'Daftar pengumuman sistem global.');
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:1000'],
            'level' => ['required', 'in:info,warning,urgent'],
        ]);

        $platformDb = DB::connection('platform');
        $raw = $platformDb->table('platform_settings')
            ->where('setting_key', 'platform_announcements')
            ->value('setting_value');
        $items = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($items)) {
            $items = [];
        }

        $nextId = empty($items) ? 1 : (max(array_map(fn ($item) => (int) ($item['id'] ?? 0), $items)) + 1);
        $now = now()->toDateTimeString();
        $newItem = [
            'id' => $nextId,
            'title' => $validated['title'],
            'message' => $validated['message'],
            'level' => $validated['level'],
            'is_active' => true,
            'created_at' => $now,
        ];
        $items[] = $newItem;

        $platformDb->table('platform_settings')->updateOrInsert(
            ['setting_key' => 'platform_announcements'],
            [
                'setting_value' => json_encode(array_values($items)),
                'value_type' => 'json',
                'updated_by_platform_user_id' => $request->user()?->id,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->recordPlatformActivity(
            $request,
            'ANNOUNCEMENT_PUBLISHED',
            "Mempublikasikan pengumuman global \"{$validated['title']}\" (level: {$validated['level']}).",
            'PlatformAnnouncement',
            $nextId
        );

        return ApiResponse::success($newItem, 'Pengumuman global berhasil dipublikasikan.', Response::HTTP_CREATED);
    }

    public function toggleAnnouncement(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $platformDb = DB::connection('platform');
        $raw = $platformDb->table('platform_settings')
            ->where('setting_key', 'platform_announcements')
            ->value('setting_value');
        $items = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($items)) {
            $items = [];
        }

        $foundIndex = null;
        foreach ($items as $idx => $item) {
            if ((int) ($item['id'] ?? 0) === $id) {
                $foundIndex = $idx;
                break;
            }
        }

        if ($foundIndex === null) {
            return ApiResponse::error(
                title: 'Pengumuman Tidak Ditemukan',
                message: "Pengumuman ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_ANNOUNCEMENT_NOT_FOUND'
            );
        }

        $newActive = !((bool) ($items[$foundIndex]['is_active'] ?? true));
        $items[$foundIndex]['is_active'] = $newActive;
        $title = (string) ($items[$foundIndex]['title'] ?? '');

        $platformDb->table('platform_settings')
            ->where('setting_key', 'platform_announcements')
            ->update([
                'setting_value' => json_encode(array_values($items)),
                'updated_by_platform_user_id' => $request->user()?->id,
                'updated_at' => now(),
            ]);

        $this->recordPlatformActivity(
            $request,
            'ANNOUNCEMENT_TOGGLED',
            "Mengubah status tayang pengumuman \"{$title}\" menjadi " . ($newActive ? 'aktif' : 'non-aktif') . '.',
            'PlatformAnnouncement',
            $id
        );

        return ApiResponse::success([
            'id' => $id,
            'is_active' => $newActive,
        ], 'Status pengumuman diperbarui.');
    }

    public function consoleAudit(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $search = trim((string) $request->query('search', ''));

        $activities = DB::table('activity_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select(
                'a.id',
                'a.action',
                'a.module',
                'a.description',
                'a.ip_address',
                'a.created_at',
                'u.name as actor_name',
                'u.role as actor_role'
            )
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('a.action', 'like', "%{$search}%")
                        ->orWhere('a.description', 'like', "%{$search}%")
                        ->orWhere('u.name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('a.id')
            ->limit(100)
            ->get()
            ->map(fn ($r) => [
                'id' => 'act-' . $r->id,
                'actor_name' => $r->actor_name ? "{$r->actor_name}" . ($r->actor_role ? " ({$r->actor_role})" : '') : 'System',
                'action' => strtoupper($r->action),
                'module' => $r->module,
                'description' => $r->description,
                'ip_address' => $r->ip_address ?: '127.0.0.1',
                'created_at' => $r->created_at,
            ]);

        return ApiResponse::success($activities, 'Log audit aktivitas platform.');
    }

    private function ensureCanonicalModules(): void
    {
        if (DB::table('modules')->count() > 0) {
            return;
        }

        $defaults = [
            ['code' => 'pos_sales', 'name' => 'Kasir POS & Penjualan', 'description' => 'Transaksi kasir, shift, retur, dan struk thermal', 'is_core' => true],
            ['code' => 'catalog', 'name' => 'Master Katalog Produk', 'description' => 'Produk, varian, harga cabang, dan barcode', 'is_core' => true],
            ['code' => 'inventory', 'name' => 'Stok & Gudang FIFO', 'description' => 'Multi-gudang, kartu stok, dan stok opname', 'is_core' => true],
            ['code' => 'crm', 'name' => 'CRM & Loyalitas Pelanggan', 'description' => 'Member, poin loyalitas, dan piutang B2B', 'is_core' => false],
            ['code' => 'finance_sak', 'name' => 'Akuntansi SAK EMKM', 'description' => 'Buku kas, jurnal double-entry, laba rugi, dan neraca', 'is_core' => false],
            ['code' => 'procurement', 'name' => 'Pengadaan & PO Supplier', 'description' => 'Purchase order, penerimaan barang, dan hutang supplier', 'is_core' => false],
            ['code' => 'omnichannel', 'name' => 'Webstore & Omnichannel', 'description' => 'Toko online publik dan sinkronisasi order', 'is_core' => false],
            ['code' => 'tax', 'name' => 'Pajak & Pembulatan', 'description' => 'PPN, pajak daerah, dan aturan pembulatan struk', 'is_core' => false],
            ['code' => 'reporting', 'name' => 'Executive BI & Ekspor', 'description' => 'Analitik margin dan ekspor CSV/laporan', 'is_core' => false],
        ];

        $now = now();
        foreach ($defaults as $mod) {
            DB::table('modules')->insert([
                'code' => $mod['code'],
                'name' => $mod['name'],
                'description' => $mod['description'],
                'is_core' => $mod['is_core'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function tenantDetail(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $tenant = DB::table('tenants as t')
            ->leftJoin('users as u', 'u.id', '=', 't.owner_user_id')
            ->where('t.id', $id)
            ->select(
                't.*',
                'u.name as owner_name',
                'u.email as owner_email',
                'u.phone as owner_phone'
            )
            ->first();

        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: "Tenant dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $this->ensureCanonicalModules();

        $subscription = DB::table('tenant_subscriptions as ts')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->where('ts.tenant_id', $id)
            ->orderByDesc('ts.id')
            ->select('ts.*', 'sp.name as plan_name', 'sp.code as plan_code')
            ->first();

        $plans = DB::table('subscription_plans')
            ->where('is_active', true)
            ->orderBy('price_monthly')
            ->get(['id', 'code', 'name', 'price_monthly', 'price_yearly'])
            ->map(function ($p) {
                $ents = DB::table('plan_entitlements')
                    ->where('subscription_plan_id', $p->id)
                    ->pluck('entitlement_value', 'entitlement_key');
                $rawTiers = isset($ents['billing_tiers']) ? json_decode($ents['billing_tiers'], true) : null;
                return [
                    'id' => (int) $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'price_monthly' => (float) $p->price_monthly,
                    'price_yearly' => (float) $p->price_yearly,
                    'trial_days' => (int) ($ents['trial_days'] ?? 14),
                    'billing_tiers' => $this->normalizeBillingTiers((float) $p->price_monthly, (float) $p->price_yearly, is_array($rawTiers) ? $rawTiers : null),
                ];
            });

        $allModules = DB::table('modules')->where('is_active', true)->orderBy('id')->get();
        $overrides = DB::table('tenant_modules')->where('tenant_id', $id)->pluck('is_enabled', 'module_id');

        $modules = $allModules->map(fn ($m) => [
            'id' => (int) $m->id,
            'code' => $m->code,
            'name' => $m->name,
            'description' => $m->description,
            'is_core' => (bool) $m->is_core,
            'is_enabled' => isset($overrides[$m->id]) ? (bool) $overrides[$m->id] : true,
        ]);

        $domains = DB::table('tenant_domains')->where('tenant_id', $id)->orderByDesc('is_primary')->get();
        $entitlements = app(TenantEntitlementService::class)->getEffectiveEntitlements($id);

        $cutoff = now()->subDays(14);
        $lastSaleAt = DB::table('sales')->where('tenant_id', $id)->max('created_at');
        $lastProductAt = DB::table('products')->where('tenant_id', $id)->max('updated_at');
        $lastShiftAt = DB::table('cashier_shifts')->where('tenant_id', $id)->max('updated_at');
        $lastLogAt = DB::table('activity_logs')->where('tenant_id', $id)->max('created_at');

        $activityCandidates = array_filter([
            'Transaksi POS' => $lastSaleAt,
            'Kelola Produk' => $lastProductAt,
            'Shift Kasir' => $lastShiftAt,
            'Aktivitas Sistem' => $lastLogAt,
            'Pendaftaran Toko' => $tenant->created_at,
        ]);

        $lastActivityAt = null;
        $lastActivityLabel = 'Belum ada aktivitas';
        foreach ($activityCandidates as $label => $ts) {
            if ($lastActivityAt === null || $ts > $lastActivityAt) {
                $lastActivityAt = $ts;
                $lastActivityLabel = $label;
            }
        }

        $sales30d = DB::table('sales')
            ->where('tenant_id', $id)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();
        $gmv30d = (float) DB::table('sales')
            ->where('tenant_id', $id)
            ->where('created_at', '>=', now()->subDays(30))
            ->sum('grand_total');
        $riskStatus = (!$lastSaleAt || $lastSaleAt < $cutoff->toDateTimeString()) ? 'at_risk' : 'healthy';

        $branches = DB::table('branches')
            ->where('tenant_id', $id)
            ->orderByDesc('is_main_branch')
            ->orderBy('id')
            ->get(['id', 'branch_code', 'name', 'branch_type', 'phone', 'address', 'is_main_branch', 'status', 'created_at']);

        $staff = DB::table('tenant_users as tu')
            ->join('users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $id)
            ->orderBy('tu.id')
            ->get(['u.id', 'u.name', 'u.email', 'u.phone', 'u.role', 'tu.membership_status', 'tu.joined_at']);

        $invoices = DB::table('saas_invoices as inv')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'inv.subscription_plan_id')
            ->where('inv.tenant_id', $id)
            ->orderByDesc('inv.id')
            ->limit(30)
            ->get([
                'inv.id',
                'inv.invoice_number',
                'sp.name as plan_name',
                'inv.duration_months',
                'inv.total_payable',
                'inv.payment_mode',
                'inv.status',
                'inv.due_date',
                'inv.paid_at',
                'inv.created_at',
            ]);

        $recentSales = DB::table('sales as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->where('s.tenant_id', $id)
            ->orderByDesc('s.id')
            ->limit(20)
            ->get([
                's.id',
                's.invoice_number',
                's.sale_date',
                's.order_type',
                's.grand_total',
                's.payment_status',
                's.status',
                'u.name as cashier_name',
                'b.name as branch_name',
            ]);

        $activityLogs = DB::table('activity_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.tenant_id', $id)
            ->orderByDesc('a.id')
            ->limit(30)
            ->get([
                'a.id',
                'a.module',
                'a.action',
                'a.description',
                'a.ip_address',
                'a.created_at',
                'u.name as actor_name',
                'u.role as actor_role',
            ]);

        $tickets = DB::table('system_notifications as n')
            ->leftJoin('users as pic', 'pic.id', '=', 'n.source_id')
            ->where('n.tenant_id', $id)
            ->where('n.category', 'system')
            ->where('n.source_type', 'support_ticket')
            ->orderByDesc('n.id')
            ->limit(15)
            ->get([
                'n.id',
                'n.title as subject',
                'n.body as description',
                'n.action_url as priority',
                'n.delivery_status',
                'pic.name as assigned_to_name',
                'n.error_message as follow_up_note',
                'n.created_at',
            ]);

        return ApiResponse::success([
            'tenant' => [
                'id' => (int) $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'business_code' => $tenant->business_code,
                'legal_name' => $tenant->legal_name,
                'tax_number' => $tenant->tax_number,
                'timezone' => $tenant->timezone,
                'currency' => $tenant->currency,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'address' => $tenant->address,
                'status' => $tenant->status,
                'created_at' => $tenant->created_at,
                'owner_name' => $tenant->owner_name ?: 'Pemilik Toko',
                'owner_email' => $tenant->owner_email ?: $tenant->email,
                'owner_phone' => $tenant->owner_phone ?: $tenant->phone,
                'branches_count' => $branches->count(),
                'users_count' => $staff->count(),
                'products_count' => DB::table('products')->where('tenant_id', $id)->count(),
                'sales_count' => DB::table('sales')->where('tenant_id', $id)->count(),
                'total_gmv' => (float) DB::table('sales')->where('tenant_id', $id)->sum('grand_total'),
                'sales_30d' => $sales30d,
                'gmv_30d' => $gmv30d,
                'last_sale_at' => $lastSaleAt,
                'last_activity_at' => $lastActivityAt,
                'last_activity_label' => $lastActivityLabel,
                'risk_status' => $riskStatus,
            ],
            'subscription' => $subscription,
            'entitlements' => $entitlements,
            'available_plans' => $plans,
            'modules' => $modules,
            'domains' => $domains,
            'branches' => $branches,
            'staff' => $staff,
            'invoices' => $invoices,
            'recent_sales' => $recentSales,
            'activity_logs' => $activityLogs,
            'tickets' => $tickets,
        ], 'Detail lengkap tenant 360.');
    }

    public function updateTenantAddons(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: 'Tenant tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'addon_extra_branches' => ['required', 'integer', 'min:0', 'max:500'],
            'addon_extra_cashiers' => ['required', 'integer', 'min:0', 'max:500'],
            'addon_extra_products' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        foreach ($validated as $key => $val) {
            $exists = DB::table('tenant_settings')
                ->where('tenant_id', $id)
                ->where('setting_key', $key)
                ->exists();

            if ($exists) {
                DB::table('tenant_settings')
                    ->where('tenant_id', $id)
                    ->where('setting_key', $key)
                    ->update(['setting_value' => (string) $val, 'updated_at' => now()]);
            } else {
                DB::table('tenant_settings')->insert([
                    'tenant_id' => $id,
                    'setting_key' => $key,
                    'setting_value' => (string) $val,
                    'setting_type' => 'integer',
                    'is_encrypted' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->recordPlatformActivity(
            $request,
            'TENANT_ADDONS_UPDATED',
            "Memperbarui Add-On kuota tenant \"{$tenant->name}\" (+{$validated['addon_extra_branches']} cabang, +{$validated['addon_extra_cashiers']} kasir, +{$validated['addon_extra_products']} produk).",
            'Tenant',
            $id
        );

        return ApiResponse::success(
            app(TenantEntitlementService::class)->getEffectiveEntitlements($id),
            'Add-On kuota tenant berhasil disimpan.'
        );
    }

    public function updateTenantSubscription(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $platformDb = DB::connection('platform');
        $tenant = $platformDb->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: "Tenant dengan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:platform.subscription_plans,id'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
            'duration_months' => ['nullable', 'integer', 'in:1,12'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'custom_end_date' => ['nullable', 'date'],
            'status' => ['required', 'in:trial,active,past_due,suspended'],
        ]);

        $durationMonths = (int) ($validated['duration_months'] ?? (($validated['billing_cycle'] ?? 'monthly') === 'yearly' ? 12 : 1));
        $billingCycle = $durationMonths >= 12 ? 'yearly' : 'monthly';

        if (!empty($validated['custom_end_date'])) {
            $endDate = \Carbon\Carbon::parse($validated['custom_end_date'])->endOfDay();
        } elseif ($validated['status'] === 'trial') {
            $defaultTrialDays = (int) ($platformDb->table('platform_settings')
                ->where('setting_key', 'trial_days')
                ->value('setting_value') ?? 30);
            $trialDays = (int) ($validated['trial_days'] ?? $defaultTrialDays);
            $endDate = now()->addDays(max(1, $trialDays));
        } else {
            $endDate = now()->addMonths($durationMonths);
        }

        $existing = $platformDb->table('tenant_subscriptions')->where('tenant_id', $id)->orderByDesc('id')->first();

        if ($existing) {
            $platformDb->table('tenant_subscriptions')->where('id', $existing->id)->update([
                'subscription_plan_id' => $validated['subscription_plan_id'],
                'billing_cycle' => $billingCycle,
                'status' => $validated['status'],
                'ends_at' => $endDate,
                'trial_ends_at' => $validated['status'] === 'trial' ? $endDate : $existing->trial_ends_at,
                'updated_at' => now(),
            ]);
        } else {
            $platformDb->table('tenant_subscriptions')->insert([
                'tenant_id' => $id,
                'subscription_plan_id' => $validated['subscription_plan_id'],
                'starts_at' => now(),
                'ends_at' => $endDate,
                'trial_ends_at' => $validated['status'] === 'trial' ? $endDate : null,
                'billing_cycle' => $billingCycle,
                'status' => $validated['status'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        TenantEntitlementService::forgetCache($id);

        $plan = $platformDb->table('subscription_plans')->where('id', $validated['subscription_plan_id'])->first();
        $this->recordPlatformActivity(
            $request,
            'TENANT_PLAN_CHANGED',
            "Mengubah langganan tenant \"{$tenant->name}\" ke \"{$plan?->name}\" (status: {$validated['status']}, berlaku s/d {$endDate->format('Y-m-d')}).",
            'Tenant',
            $id
        );

        return ApiResponse::success([
            'end_date' => $endDate->toDateTimeString(),
            'ends_at' => $endDate->toDateTimeString(),
            'billing_cycle' => $billingCycle,
            'status' => $validated['status'],
        ], 'Paket langganan tenant berhasil diperbarui.');
    }

    public function toggleTenantModule(Request $request, int $id, int $moduleId): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        $module = DB::table('modules')->where('id', $moduleId)->first();
        if (!$tenant || !$module) {
            return ApiResponse::error(
                title: 'Data Tidak Ditemukan',
                message: 'Tenant atau modul tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_NOT_FOUND'
            );
        }

        $existing = DB::table('tenant_modules')
            ->where('tenant_id', $id)
            ->where('module_id', $moduleId)
            ->first();

        $nextEnabled = $existing ? !$existing->is_enabled : false;
        if ($existing) {
            DB::table('tenant_modules')->where('id', $existing->id)->update([
                'is_enabled' => $nextEnabled,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('tenant_modules')->insert([
                'tenant_id' => $id,
                'module_id' => $moduleId,
                'is_enabled' => $nextEnabled,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->recordPlatformActivity(
            $request,
            'TENANT_MODULE_TOGGLED',
            ($nextEnabled ? 'Mengaktifkan' : 'Menonaktifkan') . " modul \"{$module->name}\" untuk tenant \"{$tenant->name}\".",
            'Tenant',
            $id
        );

        return ApiResponse::success(['is_enabled' => $nextEnabled], 'Status modul tenant diperbarui.');
    }

    public function storeTenantDomain(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $tenant = DB::connection('platform')->table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return ApiResponse::error(
                title: 'Tenant Tidak Ditemukan',
                message: 'Tenant tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TENANT_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],
            'domain_type' => ['nullable', 'in:custom,subdomain'],
            'force_verify' => ['nullable', 'boolean'],
        ]);

        $domainName = strtolower(trim($validated['domain']));
        if (DB::table('tenant_domains')->where('domain', $domainName)->exists()) {
            return ApiResponse::error(
                title: 'Domain Sudah Terdaftar',
                message: "Domain {$domainName} sudah digunakan oleh tenant lain.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DUPLICATE_DOMAIN'
            );
        }

        $domainType = $validated['domain_type'] ?? 'custom';
        $forceVerify = (bool) ($validated['force_verify'] ?? false);
        $isVerified = $domainType === 'subdomain' || $forceVerify;

        if (!$isVerified) {
            $baseDomain = strtolower((string) config('app.base_domain', 'salampos.my.id'));
            $dnsRecords = @dns_get_record($domainName, DNS_TXT | DNS_CNAME);
            if (is_array($dnsRecords)) {
                foreach ($dnsRecords as $rec) {
                    $txt = strtolower((string) ($rec['txt'] ?? ''));
                    $target = strtolower((string) ($rec['target'] ?? ''));
                    if (
                        str_contains($txt, "salampos-verify={$tenant->business_code}") ||
                        ($target !== '' && str_ends_with($target, $baseDomain))
                    ) {
                        $isVerified = true;
                        break;
                    }
                }
            }
        }

        $isFirst = !DB::table('tenant_domains')->where('tenant_id', $id)->exists();
        $domainId = DB::table('tenant_domains')->insertGetId([
            'tenant_id' => $id,
            'domain' => $domainName,
            'domain_type' => $domainType,
            'is_verified' => $isVerified,
            'is_primary' => $isFirst,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->recordPlatformActivity(
            $request,
            'TENANT_DOMAIN_ADDED',
            "Menambahkan domain \"{$domainName}\" untuk tenant \"{$tenant->name}\" (verified=" . ($isVerified ? 'true' : 'false') . ", force_verify=" . ($forceVerify ? 'true' : 'false') . ').',
            'TenantDomain',
            $domainId,
            ['tenant_id' => $id, 'is_verified' => $isVerified, 'force_verify' => $forceVerify]
        );

        return ApiResponse::success(
            ['id' => $domainId, 'is_verified' => $isVerified],
            $isVerified
                ? 'Domain berhasil ditambahkan dan terverifikasi.'
                : 'Domain berhasil ditambahkan dengan status menunggu verifikasi DNS (TXT/CNAME).',
            Response::HTTP_CREATED
        );
    }

    public function deleteTenantDomain(Request $request, int $id, int $domainId): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        DB::table('tenant_domains')->where('id', $domainId)->where('tenant_id', $id)->delete();

        $this->recordPlatformActivity(
            $request,
            'TENANT_DOMAIN_DELETED',
            "Menghapus domain ID #{$domainId} pada tenant ID #{$id}.",
            'TenantDomain',
            $domainId,
            ['tenant_id' => $id]
        );

        return ApiResponse::success(null, 'Domain berhasil dihapus.');
    }

    public function retention(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $cutoff = now()->subDays(14);
        $tenants = DB::table('tenants')->orderBy('id')->get()->map(function ($t) use ($cutoff) {
            $lastSaleAt = DB::table('sales')->where('tenant_id', $t->id)->max('created_at');
            $lastProductAt = DB::table('products')->where('tenant_id', $t->id)->max('updated_at');
            $lastShiftAt = DB::table('cashier_shifts')->where('tenant_id', $t->id)->max('updated_at');
            $lastLogAt = DB::table('activity_logs')->where('tenant_id', $t->id)->max('created_at');

            $activityCandidates = array_filter([
                'Transaksi POS' => $lastSaleAt,
                'Kelola Produk' => $lastProductAt,
                'Shift Kasir' => $lastShiftAt,
                'Aktivitas Sistem' => $lastLogAt,
                'Pendaftaran Toko' => $t->created_at,
            ]);

            $lastActivityAt = null;
            $lastActivityLabel = 'Belum ada aktivitas';
            foreach ($activityCandidates as $label => $ts) {
                if ($lastActivityAt === null || $ts > $lastActivityAt) {
                    $lastActivityAt = $ts;
                    $lastActivityLabel = $label;
                }
            }

            $sales30d = DB::table('sales')
                ->where('tenant_id', $t->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->count();
            $gmv30d = (float) DB::table('sales')
                ->where('tenant_id', $t->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->sum('grand_total');

            $isAtRisk = !$lastSaleAt || $lastSaleAt < $cutoff->toDateTimeString();

            return [
                'id' => (int) $t->id,
                'name' => $t->name,
                'business_code' => $t->business_code,
                'status' => $t->status,
                'last_sale_at' => $lastSaleAt,
                'last_activity_at' => $lastActivityAt,
                'last_activity_label' => $lastActivityLabel,
                'sales_30d' => $sales30d,
                'gmv_30d' => $gmv30d,
                'risk_status' => $isAtRisk ? 'at_risk' : 'healthy',
            ];
        });

        $total = $tenants->count();
        $healthyCount = $tenants->where('risk_status', 'healthy')->count();
        $atRiskCount = $tenants->where('risk_status', 'at_risk')->count();
        $trialCount = DB::table('tenant_subscriptions')->where('status', 'trial')->distinct('tenant_id')->count('tenant_id');
        $paidCount = DB::table('tenant_subscriptions')->where('status', 'active')->distinct('tenant_id')->count('tenant_id');

        return ApiResponse::success([
            'summary' => [
                'total_tenants' => $total,
                'healthy_tenants' => $healthyCount,
                'at_risk_tenants' => $atRiskCount,
                'trial_tenants' => $trialCount,
                'paid_tenants' => $paidCount,
                'retention_rate' => $total > 0 ? round(($healthyCount / $total) * 100, 1) : 100,
            ],
            'tenants' => $tenants->values(),
        ], 'Analitik retensi dan deteksi churn tenant.');
    }

    public function tickets(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $rows = DB::connection('platform')->table('support_tickets as st')
            ->leftJoin('tenants as t', 't.id', '=', 'st.tenant_id')
            ->leftJoin('platform_users as pic', 'pic.id', '=', 'st.assigned_to_platform_user_id')
            ->orderByDesc('st.id')
            ->limit(100)
            ->get([
                'st.id',
                'st.ticket_code',
                'st.tenant_id',
                't.name as tenant_name',
                't.tenant_code as business_code',
                'st.subject',
                'st.description',
                'st.priority',
                'st.status',
                'st.assigned_to_platform_user_id',
                'st.assigned_to_name',
                'pic.name as pic_name',
                'st.follow_up_note',
                'st.created_at',
            ])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'ticket_code' => $r->ticket_code ?: ('TKT-' . str_pad((string) $r->id, 4, '0', STR_PAD_LEFT)),
                'tenant_id' => $r->tenant_id ? (int) $r->tenant_id : 0,
                'tenant_name' => $r->tenant_name ?: 'Umum',
                'business_code' => $r->business_code ?: '-',
                'subject' => $r->subject,
                'description' => $r->description,
                'priority' => in_array($r->priority, ['low', 'normal', 'high'], true) ? $r->priority : 'normal',
                'status' => $r->status ?: 'open',
                'assigned_to_user_id' => $r->assigned_to_platform_user_id ? (int) $r->assigned_to_platform_user_id : null,
                'assigned_to_name' => $r->pic_name ?: ($r->assigned_to_name ?: 'Belum Ditugaskan'),
                'follow_up_note' => $r->follow_up_note ?: '',
                'created_at' => $r->created_at,
            ]);

        return ApiResponse::success($rows, 'Daftar tiket bantuan tenant.');
    }

    public function storeTicket(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:platform.tenants,id'],
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:1000'],
            'priority' => ['required', 'in:low,normal,high'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:platform.platform_users,id'],
        ]);

        $platformDb = DB::connection('platform');
        $assignedId = $validated['assigned_to_user_id'] ?? null;
        $assignedName = $assignedId
            ? $platformDb->table('platform_users')->where('id', $assignedId)->value('name')
            : null;
        $ticketCode = 'TKT-' . strtoupper(Str::random(6));

        $id = $platformDb->table('support_tickets')->insertGetId([
            'tenant_id' => $validated['tenant_id'],
            'created_by_user_id' => $request->user()?->id,
            'creator_name' => $request->user()?->name,
            'ticket_code' => $ticketCode,
            'subject' => $validated['subject'],
            'description' => $validated['description'],
            'priority' => $validated['priority'],
            'status' => 'open',
            'assigned_to_platform_user_id' => $assignedId,
            'assigned_to_name' => $assignedName,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->recordPlatformActivity(
            $request,
            'SUPPORT_TICKET_CREATED',
            "Membuka tiket bantuan {$ticketCode}: \"{$validated['subject']}\".",
            'SupportTicket',
            $id,
            ['tenant_id' => (int) $validated['tenant_id']]
        );

        return ApiResponse::success([
            'id' => $id,
            'ticket_code' => $ticketCode,
        ], 'Tiket bantuan berhasil dicatat.', Response::HTTP_CREATED);
    }

    public function updateTicketStatus(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:platform.platform_users,id'],
            'follow_up_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $platformDb = DB::connection('platform');
        $ticket = $platformDb->table('support_tickets')->where('id', $id)->first();
        if (!$ticket) {
            return ApiResponse::error(
                title: 'Tiket Tidak Ditemukan',
                message: "Tiket bantuan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_TICKET_NOT_FOUND'
            );
        }

        $update = [
            'status' => $validated['status'],
            'updated_at' => now(),
        ];
        if (array_key_exists('assigned_to_user_id', $validated)) {
            $assignedId = $validated['assigned_to_user_id'];
            $update['assigned_to_platform_user_id'] = $assignedId;
            $update['assigned_to_name'] = $assignedId
                ? $platformDb->table('platform_users')->where('id', $assignedId)->value('name')
                : null;
        }
        if (array_key_exists('follow_up_note', $validated)) {
            $update['follow_up_note'] = $validated['follow_up_note'];
        }

        $platformDb->table('support_tickets')
            ->where('id', $id)
            ->update($update);

        return ApiResponse::success(['status' => $validated['status']], 'Status & tindak lanjut tiket diperbarui.');
    }

    public function notificationsInbox(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        $items = DB::table('system_notifications as n')
            ->leftJoin('tenants as t', 't.id', '=', 'n.tenant_id')
            ->leftJoin('users as pic', 'pic.id', '=', 'n.source_id')
            ->where('n.category', 'system')
            ->whereIn('n.source_type', ['support_ticket', 'subscription_request', 'platform_alert'])
            ->orderByDesc('n.id')
            ->limit(100)
            ->get([
                'n.id',
                'n.tenant_id',
                't.name as tenant_name',
                't.business_code',
                'n.title',
                'n.body',
                'n.action_url',
                'n.source_type',
                'n.source_id',
                'pic.name as assigned_to_name',
                'pic.role as assigned_to_role',
                'n.is_read',
                'n.delivery_status',
                'n.error_message as follow_up_note',
                'n.created_at',
                'n.updated_at',
            ])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'source_type' => $r->source_type,
                'type_label' => match ($r->source_type) {
                    'subscription_request' => 'Permintaan Paket',
                    'platform_alert' => 'Peringatan Sistem',
                    default => 'Tiket Bantuan',
                },
                'tenant_id' => (int) $r->tenant_id,
                'tenant_name' => $r->tenant_name ?: 'Platform',
                'business_code' => $r->business_code ?: '-',
                'title' => $r->title,
                'message' => $r->body,
                'priority' => in_array($r->action_url, ['low', 'normal', 'high'], true) ? $r->action_url : 'normal',
                'status' => match ($r->delivery_status) {
                    'delivered' => 'resolved',
                    'sent' => 'in_progress',
                    default => 'open',
                },
                'is_read' => (bool) $r->is_read,
                'assigned_to_user_id' => $r->source_id ? (int) $r->source_id : null,
                'assigned_to_name' => $r->assigned_to_name ?: 'Belum Ditugaskan',
                'assigned_to_role' => $r->assigned_to_role,
                'follow_up_note' => $r->follow_up_note ?: '',
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ]);

        $unreadCount = $items->where('is_read', false)->count();
        $staffOptions = DB::table('users')
            ->whereIn('role', ['super_admin', 'platform_finance', 'platform_support'])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return ApiResponse::success([
            'unread_count' => $unreadCount,
            'items' => $items->values(),
            'staff_options' => $staffOptions,
        ], 'Daftar notifikasi & tindak lanjut platform.');
    }

    public function followUpNotification(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $row = DB::table('system_notifications')->where('id', $id)->first();
        if (!$row) {
            return ApiResponse::error(
                title: 'Notifikasi Tidak Ditemukan',
                message: "Notifikasi ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_NOTIFICATION_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'follow_up_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $mappedStatus = match ($validated['status']) {
            'resolved' => 'delivered',
            'in_progress' => 'sent',
            default => 'pending',
        };

        DB::table('system_notifications')->where('id', $id)->update([
            'delivery_status' => $mappedStatus,
            'source_id' => $validated['assigned_to_user_id'] ?? $row->source_id,
            'error_message' => $validated['follow_up_note'] ?? $row->error_message,
            'is_read' => true,
            'read_at' => $row->read_at ?? now(),
            'updated_at' => now(),
        ]);

        $picName = $validated['assigned_to_user_id']
            ? DB::table('users')->where('id', $validated['assigned_to_user_id'])->value('name')
            : null;

        $this->recordPlatformActivity(
            $request,
            'NOTIFICATION_FOLLOWED_UP',
            "Menindaklanjuti notifikasi \"{$row->title}\" (Status: {$validated['status']}" . ($picName ? ", PIC: {$picName}" : '') . ').',
            'SystemNotification',
            $id,
            ['tenant_id' => (int) $row->tenant_id]
        );

        return ApiResponse::success(['status' => $validated['status']], 'Tindak lanjut notifikasi berhasil disimpan.');
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        DB::table('system_notifications')
            ->where('category', 'system')
            ->whereIn('source_type', ['support_ticket', 'subscription_request', 'platform_alert'])
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return ApiResponse::success(null, 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function team(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $staff = DB::connection('platform')->table('platform_users')
            ->whereNull('deleted_at')
            ->whereIn('role', ['super_admin', 'platform_admin', 'platform_finance', 'platform_support', 'support'])
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => null,
                'role' => $u->role,
                'status' => $u->is_active ? 'active' : 'inactive',
                'created_at' => $u->created_at,
            ]);

        return ApiResponse::success($staff, 'Daftar tim internal platform.');
    }

    public function storeTeamMember(Request $request): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:platform.platform_users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'max:64'],
            'role' => ['required', 'in:super_admin,platform_finance,platform_support'],
        ]);

        $id = DB::connection('platform')->table('platform_users')->insertGetId([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->recordPlatformActivity(
            $request,
            'PLATFORM_STAFF_ADDED',
            "Menambahkan staf internal platform \"{$validated['name']}\" dengan peran {$validated['role']}.",
            'PlatformUser',
            $id
        );

        return ApiResponse::success(['id' => $id], 'Anggota tim platform berhasil ditambahkan.', Response::HTTP_CREATED);
    }

    public function updateTeamRole(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'role' => ['required', 'in:super_admin,platform_finance,platform_support'],
        ]);

        if ((int) $request->user()->id === $id && $validated['role'] !== 'super_admin') {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Anda tidak dapat menurunkan peran akun Super Admin Anda sendiri.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_SELF_DEMOTE_FORBIDDEN'
            );
        }

        $platformDb = DB::connection('platform');
        $result = $platformDb->transaction(function () use ($platformDb, $id, $validated) {
            $target = $platformDb->table('platform_users')
                ->where('id', $id)
                ->whereNull('deleted_at')
                ->whereIn('role', ['super_admin', 'platform_admin', 'platform_finance', 'platform_support', 'support'])
                ->lockForUpdate()
                ->first();

            if (!$target) {
                return ['error' => 'not_found'];
            }

            if ($target->role === 'super_admin' && $validated['role'] !== 'super_admin') {
                if (!$this->hasOtherActiveSuperAdminLocked($platformDb, $id)) {
                    return ['error' => 'last_super_admin'];
                }
            }

            $platformDb->table('platform_users')->where('id', $id)->update([
                'role' => $validated['role'],
                'updated_at' => now(),
            ]);

            if ($validated['role'] !== (string) $target->role) {
                $platformDb->table('platform_personal_access_tokens')->where('tokenable_id', $id)->delete();
            }

            return [
                'error' => null,
                'target' => $target,
            ];
        });

        if ($result['error'] === 'not_found') {
            return ApiResponse::error(
                title: 'Operator Tidak Ditemukan',
                message: 'Anggota tim platform tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PLATFORM_STAFF_NOT_FOUND'
            );
        }

        if ($result['error'] === 'last_super_admin') {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Minimal harus ada satu Super Admin aktif di platform.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_LAST_SUPER_ADMIN'
            );
        }

        $target = $result['target'];
        $this->recordPlatformActivity(
            $request,
            'PLATFORM_STAFF_ROLE_UPDATED',
            "Mengubah peran operator platform \"{$target->name}\" dari {$target->role} menjadi {$validated['role']}.",
            'PlatformUser',
            $id,
            ['old_role' => $target->role, 'new_role' => $validated['role']]
        );

        return ApiResponse::success(['role' => $validated['role']], 'Peran staf platform berhasil diubah.');
    }

    public function updateTeamMember(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:platform.platform_users,email,' . $id],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:super_admin,platform_finance,platform_support'],
            'status' => ['required', 'in:active,inactive'],
            'password' => ['nullable', 'string', 'min:8', 'max:64'],
        ]);

        if ((int) $request->user()->id === $id && ($validated['role'] !== 'super_admin' || $validated['status'] !== 'active')) {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Anda tidak dapat menurunkan peran atau menonaktifkan akun Super Admin Anda sendiri.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_SELF_DEMOTE_FORBIDDEN'
            );
        }

        $platformDb = DB::connection('platform');
        $normalizedEmail = strtolower(trim($validated['email']));
        $updatePayload = [
            'name' => trim($validated['name']),
            'email' => $normalizedEmail,
            'role' => $validated['role'],
            'is_active' => $validated['status'] === 'active',
            'updated_at' => now(),
        ];

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged) {
            $updatePayload['password'] = Hash::make($validated['password']);
        }

        $result = $platformDb->transaction(function () use ($platformDb, $id, $validated, $updatePayload, $normalizedEmail, $passwordChanged, $request) {
            $target = $platformDb->table('platform_users')
                ->where('id', $id)
                ->whereNull('deleted_at')
                ->whereIn('role', ['super_admin', 'platform_admin', 'platform_finance', 'platform_support', 'support'])
                ->lockForUpdate()
                ->first();

            if (!$target) {
                return ['error' => 'not_found'];
            }

            if ($target->role === 'super_admin' && ($validated['role'] !== 'super_admin' || $validated['status'] !== 'active')) {
                if (!$this->hasOtherActiveSuperAdminLocked($platformDb, $id)) {
                    return ['error' => 'last_super_admin'];
                }
            }

            $platformDb->table('platform_users')->where('id', $id)->update($updatePayload);

            $credentialsOrRoleChanged = $normalizedEmail !== strtolower((string) $target->email)
                || $passwordChanged
                || $validated['role'] !== (string) $target->role;

            if ($validated['status'] !== 'active' || ($credentialsOrRoleChanged && (int) $request->user()->id !== $id)) {
                $platformDb->table('platform_personal_access_tokens')->where('tokenable_id', $id)->delete();
            }

            return ['error' => null];
        });

        if ($result['error'] === 'not_found') {
            return ApiResponse::error(
                title: 'Operator Tidak Ditemukan',
                message: 'Anggota tim platform tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PLATFORM_STAFF_NOT_FOUND'
            );
        }

        if ($result['error'] === 'last_super_admin') {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Minimal harus ada satu Super Admin aktif di platform.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_LAST_SUPER_ADMIN'
            );
        }

        $this->recordPlatformActivity(
            $request,
            'PLATFORM_STAFF_UPDATED',
            "Memperbarui operator platform \"{$updatePayload['name']}\" (Peran: {$validated['role']}, Status: {$validated['status']}).",
            'PlatformUser',
            $id
        );

        return ApiResponse::success(['id' => $id], 'Data operator platform berhasil diperbarui.');
    }

    public function deleteTeamMember(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureSuperAdmin($request)) {
            return $err;
        }

        if ((int) $request->user()->id === $id) {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Anda tidak dapat menghapus akun yang sedang digunakan login.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_SELF_DELETE_FORBIDDEN'
            );
        }

        $platformDb = DB::connection('platform');
        $result = $platformDb->transaction(function () use ($platformDb, $id) {
            $target = $platformDb->table('platform_users')
                ->where('id', $id)
                ->whereNull('deleted_at')
                ->whereIn('role', ['super_admin', 'platform_admin', 'platform_finance', 'platform_support', 'support'])
                ->lockForUpdate()
                ->first();

            if (!$target) {
                return ['error' => 'not_found'];
            }

            if ($target->role === 'super_admin' && !$this->hasOtherActiveSuperAdminLocked($platformDb, $id)) {
                return ['error' => 'last_super_admin'];
            }

            // Nonaktifkan akun operator platform & cabut token (jangan hard-delete agar audit_logs tetap utuh)
            $platformDb->table('platform_personal_access_tokens')->where('tokenable_id', $id)->delete();
            $platformDb->table('platform_users')->where('id', $id)->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

            return [
                'error' => null,
                'target' => $target,
            ];
        });

        if ($result['error'] === 'not_found') {
            return ApiResponse::error(
                title: 'Operator Tidak Ditemukan',
                message: 'Anggota tim platform tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PLATFORM_STAFF_NOT_FOUND'
            );
        }

        if ($result['error'] === 'last_super_admin') {
            return ApiResponse::error(
                title: 'Aksi Ditolak',
                message: 'Tidak dapat menghapus satu-satunya Super Admin aktif di platform.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_LAST_SUPER_ADMIN'
            );
        }

        $target = $result['target'];
        $this->recordPlatformActivity(
            $request,
            'PLATFORM_STAFF_DEACTIVATED',
            "Menonaktifkan operator platform \"{$target->name}\" ({$target->email}).",
            'PlatformUser',
            $id
        );

        return ApiResponse::success(['deleted' => true, 'deactivated' => true, 'status' => 'inactive'], 'Operator platform berhasil dinonaktifkan.');
    }

    private function hasOtherActiveSuperAdminLocked($platformDb, int $excludeId): bool
    {
        return $platformDb->table('platform_users')
            ->whereNull('deleted_at')
            ->where('role', 'super_admin')
            ->where('is_active', true)
            ->where('id', '!=', $excludeId)
            ->lockForUpdate()
            ->exists();
    }

    public function health(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $start = microtime(true);
        DB::connection('platform')->select('SELECT 1');
        DB::connection('operational')->select('SELECT 1');
        $dbLatencyMs = round((microtime(true) - $start) * 1000, 2);

        $pendingJobs = Schema::connection('operational')->hasTable('jobs')
            ? DB::connection('operational')->table('jobs')->count()
            : 0;
        $hasFailedJobs = Schema::connection('operational')->hasTable('failed_jobs');
        $failedJobsCount = $hasFailedJobs
            ? DB::connection('operational')->table('failed_jobs')->count()
            : 0;
        $failedJobs = $hasFailedJobs
            ? DB::connection('operational')->table('failed_jobs')
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'uuid', 'connection', 'queue', 'failed_at', 'exception'])
            : collect();

        return ApiResponse::success([
            'db_status' => 'healthy',
            'db_latency_ms' => $dbLatencyMs,
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_env' => config('app.env'),
            'pending_jobs_count' => $pendingJobs,
            'failed_jobs_count' => $failedJobsCount,
            'failed_jobs' => $failedJobs->map(fn ($j) => [
                'id' => $j->id,
                'uuid' => $j->uuid,
                'queue' => $j->queue,
                'failed_at' => $j->failed_at,
                'excerpt' => Str::limit(strtok((string) $j->exception, "\n") ?: 'Error', 140),
            ]),
            'server_resources' => $this->collectServerResources(),
        ], 'Status kesehatan sistem & antrean.');
    }

    private function collectServerResources(): array
    {
        $isLinux = PHP_OS_FAMILY === 'Linux';
        $isWindows = PHP_OS_FAMILY === 'Windows';

        $isContainer = false;
        if ($isLinux) {
            $cgroupProc = @file_get_contents('/proc/1/cgroup') ?: '';
            $isContainer = file_exists('/.dockerenv')
                || (bool) getenv('KUBERNETES_SERVICE_HOST')
                || (bool) getenv('CONTAINER')
                || str_contains($cgroupProc, 'docker')
                || str_contains($cgroupProc, 'kubepods')
                || str_contains($cgroupProc, 'containerd')
                || str_contains($cgroupProc, 'lxc');
        }

        // 1. Disk (Bootdisk / App Volume)
        $diskPath = base_path();
        $diskTotal = (float) (@disk_total_space($diskPath) ?: 0);
        $diskFree = (float) (@disk_free_space($diskPath) ?: 0);
        $diskUsed = max(0.0, $diskTotal - $diskFree);

        // 2. CPU & Memory
        $cpuCores = 1.0;
        $cpuUsagePct = null;
        $loadAvg = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
        $load1m = is_array($loadAvg) && isset($loadAvg[0]) ? round((float) $loadAvg[0], 2) : null;
        $load5m = is_array($loadAvg) && isset($loadAvg[1]) ? round((float) $loadAvg[1], 2) : null;
        $load15m = is_array($loadAvg) && isset($loadAvg[2]) ? round((float) $loadAvg[2], 2) : null;

        $memTotalBytes = 0.0;
        $memUsedBytes = 0.0;
        $memSource = 'unavailable';

        if ($isLinux) {
            // CPU cores from cgroup v2/v1 or /proc/cpuinfo
            $procCpuInfo = @file_get_contents('/proc/cpuinfo') ?: '';
            $hostCores = max(1, substr_count($procCpuInfo, 'processor'));
            $cpuCores = (float) $hostCores;

            if ($isContainer && is_readable('/sys/fs/cgroup/cpu.max')) {
                $parts = preg_split('/\s+/', trim((string) @file_get_contents('/sys/fs/cgroup/cpu.max')));
                if (is_array($parts) && count($parts) >= 2 && $parts[0] !== 'max' && (int) $parts[1] > 0) {
                    $quotaCores = (float) $parts[0] / (float) $parts[1];
                    if ($quotaCores > 0) {
                        $cpuCores = round(min($hostCores, $quotaCores), 2);
                    }
                }
            } elseif ($isContainer && is_readable('/sys/fs/cgroup/cpu/cpu.cfs_quota_us') && is_readable('/sys/fs/cgroup/cpu/cpu.cfs_period_us')) {
                $quota = (int) trim((string) @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_quota_us'));
                $period = (int) trim((string) @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_period_us'));
                if ($quota > 0 && $period > 0) {
                    $cpuCores = round(min($hostCores, $quota / $period), 2);
                }
            }

            if ($load1m !== null && $cpuCores > 0) {
                $cpuUsagePct = min(100.0, round(($load1m / $cpuCores) * 100, 1));
            }

            // Memory: cgroup v2 -> cgroup v1 -> /proc/meminfo
            if ($isContainer && is_readable('/sys/fs/cgroup/memory.max') && is_readable('/sys/fs/cgroup/memory.current')) {
                $rawMax = trim((string) @file_get_contents('/sys/fs/cgroup/memory.max'));
                $rawCurr = trim((string) @file_get_contents('/sys/fs/cgroup/memory.current'));
                if ($rawMax !== 'max' && is_numeric($rawMax) && is_numeric($rawCurr)) {
                    $memTotalBytes = (float) $rawMax;
                    $memUsedBytes = (float) $rawCurr;
                    $memSource = 'cgroup_v2';
                }
            } elseif ($isContainer && is_readable('/sys/fs/cgroup/memory/memory.limit_in_bytes') && is_readable('/sys/fs/cgroup/memory/memory.usage_in_bytes')) {
                $rawMax = (float) trim((string) @file_get_contents('/sys/fs/cgroup/memory/memory.limit_in_bytes'));
                $rawCurr = (float) trim((string) @file_get_contents('/sys/fs/cgroup/memory/memory.usage_in_bytes'));
                if ($rawMax > 0 && $rawMax < 1e15) {
                    $memTotalBytes = $rawMax;
                    $memUsedBytes = $rawCurr;
                    $memSource = 'cgroup_v1';
                }
            }

            if ($memTotalBytes <= 0 && is_readable('/proc/meminfo')) {
                $memInfo = (string) @file_get_contents('/proc/meminfo');
                if (preg_match('/MemTotal:\s+(\d+)\s+kB/i', $memInfo, $mTot)) {
                    $memTotalBytes = (float) $mTot[1] * 1024;
                    $availKb = 0.0;
                    if (preg_match('/MemAvailable:\s+(\d+)\s+kB/i', $memInfo, $mAv)) {
                        $availKb = (float) $mAv[1];
                    } elseif (preg_match('/MemFree:\s+(\d+)\s+kB/i', $memInfo, $mFr)) {
                        $availKb = (float) $mFr[1];
                    }
                    $memUsedBytes = max(0.0, $memTotalBytes - ($availKb * 1024));
                    $memSource = 'proc_meminfo';
                }
            }
        } elseif ($isWindows) {
            $cpuOut = @shell_exec('wmic cpu get NumberOfLogicalProcessors,LoadPercentage /value 2>NUL') ?: '';
            if (preg_match('/NumberOfLogicalProcessors=(\d+)/i', $cpuOut, $mCores)) {
                $cpuCores = (float) max(1, (int) $mCores[1]);
            }
            if (preg_match('/LoadPercentage=(\d+)/i', $cpuOut, $mLoad)) {
                $cpuUsagePct = (float) min(100, max(0, (int) $mLoad[1]));
            }

            $osOut = @shell_exec('wmic OS get TotalVisibleMemorySize,FreePhysicalMemory /value 2>NUL') ?: '';
            if (preg_match('/TotalVisibleMemorySize=(\d+)/i', $osOut, $mTot) && preg_match('/FreePhysicalMemory=(\d+)/i', $osOut, $mFree)) {
                $memTotalBytes = (float) $mTot[1] * 1024;
                $freeBytes = (float) $mFree[1] * 1024;
                $memUsedBytes = max(0.0, $memTotalBytes - $freeBytes);
                $memSource = 'wmic_os';
            }
        }

        $memFreeBytes = max(0.0, $memTotalBytes - $memUsedBytes);

        return [
            'hostname' => gethostname() ?: 'localhost',
            'os' => PHP_OS_FAMILY . ' (' . php_uname('r') . ')',
            'is_container' => $isContainer,
            'environment_label' => $isContainer
                ? 'Container Runtime (Docker / K8s)'
                : 'Host Server (' . PHP_OS_FAMILY . ')',
            'cpu' => [
                'cores' => $cpuCores,
                'usage_percent' => $cpuUsagePct,
                'load_1m' => $load1m,
                'load_5m' => $load5m,
                'load_15m' => $load15m,
            ],
            'memory' => [
                'total_bytes' => $memTotalBytes,
                'used_bytes' => $memUsedBytes,
                'free_bytes' => $memFreeBytes,
                'usage_percent' => $memTotalBytes > 0 ? round(($memUsedBytes / $memTotalBytes) * 100, 1) : null,
                'source' => $memSource,
            ],
            'disk' => [
                'path' => $diskPath,
                'total_bytes' => $diskTotal,
                'used_bytes' => $diskUsed,
                'free_bytes' => $diskFree,
                'usage_percent' => $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100, 1) : null,
            ],
            'php_memory_limit' => ini_get('memory_limit') ?: '-',
            'php_memory_usage_bytes' => memory_get_usage(true),
            'collected_at' => now()->toIso8601String(),
        ];
    }

    public function notes(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        $rows = DB::table('system_notifications')
            ->where('category', 'system')
            ->where('source_type', 'admin_note')
            ->orderByDesc('is_read')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'title' => $r->title,
                'content' => $r->body,
                'tag' => in_array($r->action_url, ['umum', 'penting', 'todo', 'ide'], true) ? $r->action_url : 'umum',
                'is_pinned' => (bool) $r->is_read,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ]);

        return ApiResponse::success($rows, 'Daftar catatan admin platform.');
    }

    public function storeNote(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
            'tag' => ['nullable', 'in:umum,penting,todo,ide'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $id = DB::table('system_notifications')->insertGetId([
            'tenant_id' => 1,
            'user_id' => $request->user()->id,
            'template_id' => null,
            'title' => $validated['title'],
            'body' => $validated['content'],
            'category' => 'system',
            'channel' => 'in_app',
            'action_url' => $validated['tag'] ?? 'umum',
            'source_type' => 'admin_note',
            'source_id' => null,
            'is_read' => (bool) ($validated['is_pinned'] ?? false),
            'delivery_status' => 'sent',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ApiResponse::success(['id' => $id], 'Catatan berhasil disimpan.', Response::HTTP_CREATED);
    }

    public function updateNote(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        $row = DB::table('system_notifications')
            ->where('id', $id)
            ->where('category', 'system')
            ->where('source_type', 'admin_note')
            ->first();

        if (!$row) {
            return ApiResponse::error(
                title: 'Catatan Tidak Ditemukan',
                message: "Catatan ID {$id} tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_NOTE_NOT_FOUND'
            );
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'content' => ['sometimes', 'required', 'string', 'max:5000'],
            'tag' => ['sometimes', 'in:umum,penting,todo,ide'],
            'is_pinned' => ['sometimes', 'boolean'],
        ]);

        DB::table('system_notifications')->where('id', $id)->update([
            'title' => $validated['title'] ?? $row->title,
            'body' => $validated['content'] ?? $row->body,
            'action_url' => $validated['tag'] ?? $row->action_url,
            'is_read' => array_key_exists('is_pinned', $validated) ? (bool) $validated['is_pinned'] : $row->is_read,
            'updated_at' => now(),
        ]);

        return ApiResponse::success(['id' => $id], 'Catatan berhasil diperbarui.');
    }

    public function deleteNote(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_finance', 'platform_support'])) {
            return $err;
        }

        DB::table('system_notifications')
            ->where('id', $id)
            ->where('category', 'system')
            ->where('source_type', 'admin_note')
            ->delete();

        return ApiResponse::success(null, 'Catatan berhasil dihapus.');
    }

    // =========================================================================
    // USER MANAGEMENT (PENGGUNA TOKO LINTAS EKOSISTEM) & USER ACTIVITY
    // =========================================================================

    private const PLATFORM_STAFF_ROLES = ['super_admin', 'platform_support', 'platform_finance'];

    /**
     * Daftar seluruh pengguna toko/ekosistem lintas tenant (terpisah dari Tim Platform).
     * GET /api/v2/platform/users
     */
    public function tenantUsers(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $search = trim((string) $request->query('search', ''));
        $tenantId = $request->query('tenant_id') ? (int) $request->query('tenant_id') : null;
        $status = trim((string) $request->query('status', ''));
        $role = trim((string) $request->query('role', ''));

        $baseQuery = DB::table('users as u')
            ->whereNotIn('u.role', self::PLATFORM_STAFF_ROLES);

        // Ringkasan global pengguna toko
        $totalCount = (clone $baseQuery)->count();
        $activeCount = (clone $baseQuery)->where('u.status', 'active')->count();
        $inactiveCount = (clone $baseQuery)->where('u.status', 'inactive')->count();
        $blockedCount = (clone $baseQuery)->where('u.status', 'suspended')->count();
        $inactive30dCount = (clone $baseQuery)
            ->where('u.status', 'active')
            ->where(function ($q) {
                $q->whereNull('u.last_login_at')
                    ->orWhere('u.last_login_at', '<', now()->subDays(30));
            })
            ->count();

        $listQuery = (clone $baseQuery);

        if ($tenantId) {
            $listQuery->whereExists(function ($q) use ($tenantId) {
                $q->select(DB::raw(1))
                    ->from('tenant_users as tu')
                    ->whereColumn('tu.user_id', 'u.id')
                    ->where('tu.tenant_id', $tenantId);
            });
        }

        if ($status !== '' && $status !== 'all') {
            if ($status === 'non_active') {
                $listQuery->whereIn('u.status', ['inactive', 'suspended']);
            } else {
                $listQuery->where('u.status', $status);
            }
        }

        if ($role !== '' && $role !== 'all') {
            $listQuery->where('u.role', $role);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $listQuery->where(function ($q) use ($like) {
                $q->where('u.name', 'like', $like)
                    ->orWhere('u.email', 'like', $like)
                    ->orWhere('u.phone', 'like', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->select(DB::raw(1))
                            ->from('tenant_users as tu')
                            ->join('tenants as t', 't.id', '=', 'tu.tenant_id')
                            ->whereColumn('tu.user_id', 'u.id')
                            ->where('t.name', 'like', $like);
                    });
            });
        }

        $users = $listQuery
            ->orderByDesc('u.last_login_at')
            ->orderByDesc('u.id')
            ->limit(200)
            ->get([
                'u.id',
                'u.name',
                'u.email',
                'u.phone',
                'u.role',
                'u.status',
                'u.last_login_at',
                'u.created_at',
            ]);

        $userIds = $users->pluck('id')->all();

        $membershipsByUser = empty($userIds)
            ? collect()
            : DB::table('tenant_users as tu')
                ->join('tenants as t', 't.id', '=', 'tu.tenant_id')
                ->whereIn('tu.user_id', $userIds)
                ->select('tu.user_id', 't.id as tenant_id', 't.name as tenant_name', 't.slug as tenant_slug', 'tu.membership_status')
                ->get()
                ->groupBy('user_id');

        $sessionCountsByUser = empty($userIds)
            ? collect()
            : DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $userIds)
                ->select('tokenable_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('tokenable_id')
                ->pluck('cnt', 'tokenable_id');

        $items = $users->map(function ($u) use ($membershipsByUser, $sessionCountsByUser) {
            $userTenants = ($membershipsByUser->get($u->id) ?? collect())->map(fn ($m) => [
                'id' => (int) $m->tenant_id,
                'name' => $m->tenant_name,
                'slug' => $m->tenant_slug,
                'membership_status' => $m->membership_status,
            ])->values()->all();

            return [
                'id' => (int) $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->role,
                'status' => $u->status,
                'last_login_at' => $u->last_login_at,
                'created_at' => $u->created_at,
                'active_sessions_count' => (int) ($sessionCountsByUser[$u->id] ?? 0),
                'tenants' => $userTenants,
            ];
        })->values();

        $tenantOptions = DB::table('tenants')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return ApiResponse::success([
            'summary' => [
                'total' => $totalCount,
                'active' => $activeCount,
                'inactive' => $inactiveCount,
                'blocked' => $blockedCount,
                'inactive_30d' => $inactive30dCount,
            ],
            'tenants' => $tenantOptions,
            'items' => $items,
        ], 'Daftar pengguna toko lintas ekosistem berhasil dimuat.');
    }

    /**
     * Detail pengguna toko: profil, daftar tenant & cabang, sesi aktif, dan riwayat aktivitas.
     * GET /api/v2/platform/users/{id}
     */
    public function tenantUserDetail(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $user = DB::table('users')
            ->where('id', $id)
            ->whereNotIn('role', self::PLATFORM_STAFF_ROLES)
            ->first(['id', 'name', 'email', 'phone', 'role', 'status', 'last_login_at', 'created_at']);

        if (!$user) {
            return ApiResponse::error(
                title: 'Pengguna Tidak Ditemukan',
                message: 'Akun pengguna toko tidak ditemukan.',
                statusCode: 404,
                errorCode: 'ERR_USER_NOT_FOUND'
            );
        }

        $tenants = DB::table('tenant_users as tu')
            ->join('tenants as t', 't.id', '=', 'tu.tenant_id')
            ->where('tu.user_id', $id)
            ->select('t.id', 't.name', 't.slug', 't.status as tenant_status', 'tu.membership_status', 'tu.joined_at')
            ->get();

        $branches = DB::table('user_branch_access as uba')
            ->join('branches as b', 'b.id', '=', 'uba.branch_id')
            ->where('uba.user_id', $id)
            ->select('uba.tenant_id', 'b.id as branch_id', 'b.name as branch_name')
            ->get()
            ->groupBy('tenant_id');

        $tenantsWithBranches = $tenants->map(function ($t) use ($branches) {
            $assigned = ($branches->get($t->id) ?? collect())->pluck('branch_name')->values()->all();
            return [
                'id' => (int) $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'tenant_status' => $t->tenant_status,
                'membership_status' => $t->membership_status,
                'joined_at' => $t->joined_at,
                'branches' => empty($assigned) ? ['Semua Cabang'] : $assigned,
            ];
        })->values();

        $sessions = DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'last_used_at', 'created_at']);

        $activities = DB::table('activity_logs as al')
            ->leftJoin('tenants as t', 't.id', '=', 'al.tenant_id')
            ->where('al.user_id', $id)
            ->orderByDesc('al.id')
            ->limit(30)
            ->get([
                'al.id',
                'al.action',
                'al.module',
                'al.description',
                'al.ip_address',
                'al.created_at',
                't.name as tenant_name',
            ]);

        return ApiResponse::success([
            'user' => $user,
            'tenants' => $tenantsWithBranches,
            'sessions' => $sessions,
            'activities' => $activities,
        ], 'Detail pengguna toko berhasil dimuat.');
    }

    /**
     * Ubah status akun pengguna toko (active / inactive / suspended) + cabut sesi otomatis saat nonaktif/blokir.
     * POST /api/v2/platform/users/{id}/status
     */
    public function updateTenantUserStatus(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,suspended'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $target = User::query()
            ->where('id', $id)
            ->whereNotIn('role', self::PLATFORM_STAFF_ROLES)
            ->first();

        if (!$target) {
            return ApiResponse::error(
                title: 'Pengguna Tidak Ditemukan',
                message: 'Akun pengguna toko tidak ditemukan atau termasuk staf platform.',
                statusCode: 404,
                errorCode: 'ERR_USER_NOT_FOUND'
            );
        }

        if ($this->isTargetTenantOwner($target) && strtolower((string) ($request->user()?->role ?? '')) !== 'super_admin') {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Super Admin yang dapat mengubah status akun Pemilik Toko.',
                statusCode: 403,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        $oldStatus = $target->status;
        $target->update(['status' => $validated['status']]);

        $revokedTokens = 0;
        if ($validated['status'] !== 'active') {
            $revokedTokens = $target->tokens()->delete();
        }

        $actor = $request->user();
        $primaryTenantId = DB::table('tenant_users')->where('user_id', $target->id)->value('tenant_id');
        DB::table('activity_logs')->insert([
            'tenant_id' => $primaryTenantId,
            'user_id' => $actor?->id,
            'action' => 'platform.user.status_changed',
            'module' => 'platform',
            'description' => "Status akun {$target->name} ({$target->email}) diubah dari {$oldStatus} ke {$validated['status']}. Alasan: {$validated['reason']}",
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return ApiResponse::success([
            'id' => $target->id,
            'status' => $target->status,
            'revoked_tokens_count' => $revokedTokens,
        ], 'Status akun pengguna berhasil diperbarui.');
    }

    /**
     * Cabut paksa sesi/perangkat aktif pengguna toko (Force Logout).
     * POST /api/v2/platform/users/{id}/revoke-sessions
     */
    public function revokeTenantUserSessions(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'token_id' => ['nullable', 'integer'],
        ]);

        $target = User::query()
            ->where('id', $id)
            ->whereNotIn('role', self::PLATFORM_STAFF_ROLES)
            ->first();

        if (!$target) {
            return ApiResponse::error(
                title: 'Pengguna Tidak Ditemukan',
                message: 'Akun pengguna toko tidak ditemukan.',
                statusCode: 404,
                errorCode: 'ERR_USER_NOT_FOUND'
            );
        }

        if ($this->isTargetTenantOwner($target) && strtolower((string) ($request->user()?->role ?? '')) !== 'super_admin') {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Super Admin yang dapat mereset kata sandi akun Pemilik Toko.',
                statusCode: 403,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        if (!empty($validated['token_id'])) {
            $revoked = $target->tokens()->where('id', (int) $validated['token_id'])->delete();
        } else {
            $revoked = $target->tokens()->delete();
        }

        $actor = $request->user();
        $primaryTenantId = DB::table('tenant_users')->where('user_id', $target->id)->value('tenant_id');
        DB::table('activity_logs')->insert([
            'tenant_id' => $primaryTenantId,
            'user_id' => $actor?->id,
            'action' => 'platform.user.sessions_revoked',
            'module' => 'platform',
            'description' => "Sesi login pengguna {$target->name} ({$target->email}) dicabut paksa oleh Console ({$revoked} sesi).",
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return ApiResponse::success([
            'id' => $target->id,
            'revoked_tokens_count' => $revoked,
        ], 'Sesi perangkat pengguna berhasil dicabut.');
    }

    private function isTargetTenantOwner(User $target): bool
    {
        if (strtolower((string) ($target->role ?? '')) === 'owner') {
            return true;
        }

        return DB::table('tenants')->where('owner_user_id', $target->id)->exists();
    }

    /**
     * Reset kata sandi darurat pengguna toko dari Console + cabut seluruh sesi lama.
     * POST /api/v2/platform/users/{id}/reset-password
     */
    public function resetTenantUserPassword(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $target = User::query()
            ->where('id', $id)
            ->whereNotIn('role', self::PLATFORM_STAFF_ROLES)
            ->first();

        if (!$target) {
            return ApiResponse::error(
                title: 'Pengguna Tidak Ditemukan',
                message: 'Akun pengguna toko tidak ditemukan.',
                statusCode: 404,
                errorCode: 'ERR_USER_NOT_FOUND'
            );
        }

        if ($this->isTargetTenantOwner($target) && strtolower((string) ($request->user()?->role ?? '')) !== 'super_admin') {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Super Admin yang dapat mereset kata sandi akun Pemilik Toko.',
                statusCode: 403,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        $target->update(['password' => Hash::make($validated['password'])]);
        $revoked = $target->tokens()->delete();

        $actor = $request->user();
        $primaryTenantId = DB::table('tenant_users')->where('user_id', $target->id)->value('tenant_id');
        $reason = trim((string) ($validated['reason'] ?? 'Reset darurat via Platform Console'));
        DB::table('activity_logs')->insert([
            'tenant_id' => $primaryTenantId,
            'user_id' => $actor?->id,
            'action' => 'platform.user.password_reset',
            'module' => 'platform',
            'description' => "Kata sandi {$target->name} ({$target->email}) direset dari Console ({$revoked} sesi dicabut). Catatan: {$reason}",
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return ApiResponse::success([
            'id' => $target->id,
            'revoked_tokens_count' => $revoked,
        ], 'Kata sandi pengguna berhasil direset dan seluruh sesi lama telah dicabut.');
    }

    /**
     * Monitoring User Activity lintas tenant: login terakhir, pengguna tidak aktif, jumlah user per tenant, akun terblokir, dan aktivitas penting.
     * GET /api/v2/platform/user-activity
     */
    public function userActivity(Request $request): JsonResponse
    {
        if ($err = $this->ensurePlatformRoles($request, ['super_admin', 'platform_support'])) {
            return $err;
        }

        $baseUsers = DB::table('users')->whereNotIn('role', self::PLATFORM_STAFF_ROLES);

        $totalUsers = (clone $baseUsers)->count();
        $activeUsers = (clone $baseUsers)->where('status', 'active')->count();
        $blockedUsers = (clone $baseUsers)->whereIn('status', ['inactive', 'suspended'])->count();
        $inactive30dUsers = (clone $baseUsers)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('last_login_at')
                    ->orWhere('last_login_at', '<', now()->subDays(30));
            })
            ->count();

        $tenantUserIds = (clone $baseUsers)->pluck('id')->all();
        $activeSessionsTotal = empty($tenantUserIds)
            ? 0
            : DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $tenantUserIds)
                ->count();

        $usersPerTenant = DB::table('tenants as t')
            ->leftJoin('tenant_users as tu', 'tu.tenant_id', '=', 't.id')
            ->leftJoin('users as u', function ($join) {
                $join->on('u.id', '=', 'tu.user_id')
                    ->whereNotIn('u.role', self::PLATFORM_STAFF_ROLES);
            })
            ->groupBy('t.id', 't.name', 't.slug', 't.status')
            ->select(
                't.id as tenant_id',
                't.name as tenant_name',
                't.slug',
                't.status as tenant_status',
                DB::raw('COUNT(DISTINCT u.id) as total_users'),
                DB::raw("COUNT(DISTINCT CASE WHEN u.status = 'active' THEN u.id END) as active_users")
            )
            ->orderByDesc('total_users')
            ->limit(25)
            ->get();

        $recentLogins = DB::table('users as u')
            ->whereNotIn('u.role', self::PLATFORM_STAFF_ROLES)
            ->whereNotNull('u.last_login_at')
            ->orderByDesc('u.last_login_at')
            ->limit(20)
            ->get(['u.id', 'u.name', 'u.email', 'u.role', 'u.status', 'u.last_login_at']);

        $inactiveUsers = DB::table('users as u')
            ->whereNotIn('u.role', self::PLATFORM_STAFF_ROLES)
            ->where(function ($q) {
                $q->whereNull('u.last_login_at')
                    ->orWhere('u.last_login_at', '<', now()->subDays(30));
            })
            ->orderBy('u.last_login_at')
            ->limit(20)
            ->get(['u.id', 'u.name', 'u.email', 'u.role', 'u.status', 'u.last_login_at', 'u.created_at']);

        $recentActivities = DB::table('activity_logs as al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->leftJoin('tenants as t', 't.id', '=', 'al.tenant_id')
            ->orderByDesc('al.id')
            ->limit(50)
            ->get([
                'al.id',
                'al.action',
                'al.module',
                'al.description',
                'al.ip_address',
                'al.created_at',
                'u.name as user_name',
                'u.email as user_email',
                't.name as tenant_name',
            ]);

        return ApiResponse::success([
            'summary' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'inactive_30d_users' => $inactive30dUsers,
                'blocked_users' => $blockedUsers,
                'active_sessions_total' => $activeSessionsTotal,
            ],
            'users_per_tenant' => $usersPerTenant,
            'recent_logins' => $recentLogins,
            'inactive_users' => $inactiveUsers,
            'recent_activities' => $recentActivities,
        ], 'Data aktivitas pengguna lintas ekosistem berhasil dimuat.');
    }
}
