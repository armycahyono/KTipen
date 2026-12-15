<?php

namespace App\Modules\SaaS\Application\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KTipen Simplified Plan & Capacity Entitlement Service.
 *
 * Menggantikan sistem 49-fitur & 18-addon SalamPOS dengan pemeriksaan
 * status langganan (FREE / PRO / BUSINESS / TRIAL) dan batas kapasitas
 * yang dikonfigurasi secara dinamis melalui Platform Console pada `ktipen_platform`.
 */
class TenantEntitlementService
{
    public const DEFAULT_GRACE_PERIOD_DAYS = 5;

    /**
     * Fitur lama SalamPOS yang tidak termasuk dalam produk KTipen.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_LEGACY_PREFIXES = [
        'omnichannel.',
        'storefront.',
        'accounting.',
        'tax.',
        'crm.loyalty',
        'crm.credit_limit',
        'crm.reseller',
        'pos.fnb_tables',
        'pos.discount_approval',
        'pos.whatsapp_receipt',
        'reporting.scheduled_summary',
        'reporting.executive_bi',
    ];

    public static function forgetCache(?int $tenantId = null): void
    {
        if ($tenantId !== null) {
            Cache::forget("ktipen:entitlements:tenant:{$tenantId}");
        }
    }

    /**
     * Dipertahankan sebagai no-op untuk kompatibilitas pemanggil lama.
     * KTipen tidak lagi menggunakan tabel `modules` SalamPOS.
     */
    public function ensureCanonicalModules(): void
    {
        // Intentionally no-op in KTipen
    }

    public function getEffectiveEntitlements(int $tenantId): array
    {
        $platformDb = DB::connection('platform');
        $operationalDb = DB::connection('operational');

        $tenant = $platformDb->table('tenants')->where('id', $tenantId)->first();
        $subscription = $platformDb->table('tenant_subscriptions as ts')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->where('ts.tenant_id', $tenantId)
            ->orderByDesc('ts.id')
            ->select('ts.*', 'sp.code as plan_code', 'sp.name as plan_name', 'sp.limits as plan_limits')
            ->first();

        $limits = $this->decodeLimits($subscription->plan_limits ?? null);
        $status = $this->resolveSubscriptionStatus($tenant, $subscription);
        $usage = $this->collectOperationalUsage($operationalDb, $tenantId);

        return [
            'tenant_id' => $tenantId,
            'plan_code' => $subscription->plan_code ?? 'FREE',
            'plan_name' => $subscription->plan_name ?? 'FREE',
            'subscription_status' => $status,
            'is_operational_allowed' => in_array($status, ['active', 'trial', 'grace_period'], true),
            'grace_period_days' => (int) ($limits['grace_period_days'] ?? self::DEFAULT_GRACE_PERIOD_DAYS),
            'limits' => [
                'max_branches' => (int) ($limits['max_branches'] ?? 0),
                'max_warehouses' => (int) ($limits['max_warehouses'] ?? 0),
                'max_users' => (int) ($limits['max_users'] ?? 0),
                'max_cashiers' => (int) ($limits['max_cashiers'] ?? ($limits['max_users'] ?? 0)),
                'max_staff' => (int) ($limits['max_staff'] ?? ($limits['max_users'] ?? 0)),
                'max_products' => (int) ($limits['max_products'] ?? 0),
                'max_transactions' => (int) ($limits['max_transactions'] ?? 0),
                'max_storage_gb' => (float) ($limits['max_storage_gb'] ?? 0),
            ],
            'usage' => $usage,
        ];
    }

    public function getEntitlementDetails(int $tenantId): array
    {
        $effective = $this->getEffectiveEntitlements($tenantId);

        return [
            'tenant_id' => $tenantId,
            'plan_code' => $effective['plan_code'],
            'plan_name' => $effective['plan_name'],
            'subscription_status' => $effective['subscription_status'],
            'is_operational_allowed' => $effective['is_operational_allowed'],
            'grace_period_days' => $effective['grace_period_days'],
            'quotas' => $effective['limits'],
            'usage' => $effective['usage'],
            'features' => [],
        ];
    }

    public function getQuotasSummary(int $tenantId): array
    {
        $effective = $this->getEffectiveEntitlements($tenantId);
        $limits = $effective['limits'];
        $usage = $effective['usage'];

        $build = static fn (int|float $used, int|float $limit): array => [
            'used' => $used,
            'limit' => $limit,
            'unlimited' => $limit <= 0,
            'remaining' => $limit <= 0 ? null : max(0, $limit - $used),
        ];

        return [
            'branches' => $build($usage['branches'], $limits['max_branches']),
            'warehouses' => $build($usage['warehouses'], $limits['max_warehouses']),
            'users' => $build($usage['users'], $limits['max_users']),
            'products' => $build($usage['products'], $limits['max_products']),
            'transactions' => $build($usage['transactions_this_month'], $limits['max_transactions']),
        ];
    }

    public function hasFeature(int $tenantId, string $featureKey): bool
    {
        foreach (self::EXCLUDED_LEGACY_PREFIXES as $prefix) {
            if (str_starts_with($featureKey, $prefix)) {
                return false;
            }
        }

        $effective = $this->getEffectiveEntitlements($tenantId);

        return (bool) ($effective['is_operational_allowed'] ?? false);
    }

    public function getQuota(int $tenantId, string $quotaKey): float|int
    {
        $effective = $this->getEffectiveEntitlements($tenantId);
        $limits = $effective['limits'] ?? [];

        return $limits[$quotaKey] ?? 0;
    }

    /**
     * Memeriksa apakah kapasitas resource masih tersedia untuk tenant.
     * Mengembalikan null jika diizinkan, atau pesan error jika batas paket tercapai.
     * Nilai batas <= 0 berarti tidak dibatasi (unlimited / belum dibatasi paket).
     */
    public function checkQuota(int $tenantId, string $resource): ?string
    {
        $effective = $this->getEffectiveEntitlements($tenantId);

        if (!$effective['is_operational_allowed']) {
            return 'Langganan tenant tidak aktif. Silakan perbarui status langganan terlebih dahulu.';
        }

        $limits = $effective['limits'];
        $usage = $effective['usage'];

        $map = [
            'branches' => ['used' => $usage['branches'], 'limit' => $limits['max_branches'], 'label' => 'cabang'],
            'warehouses' => ['used' => $usage['warehouses'], 'limit' => $limits['max_warehouses'], 'label' => 'gudang'],
            'users' => ['used' => $usage['users'], 'limit' => $limits['max_users'], 'label' => 'karyawan'],
            'cashiers' => ['used' => $usage['users'], 'limit' => $limits['max_cashiers'], 'label' => 'kasir'],
            'staff' => ['used' => $usage['users'], 'limit' => $limits['max_staff'], 'label' => 'karyawan'],
            'products' => ['used' => $usage['products'], 'limit' => $limits['max_products'], 'label' => 'produk'],
            'transactions' => ['used' => $usage['transactions_this_month'], 'limit' => $limits['max_transactions'], 'label' => 'transaksi bulanan'],
        ];

        if (!isset($map[$resource])) {
            return null;
        }

        $limit = (int) $map[$resource]['limit'];
        if ($limit <= 0) {
            return null;
        }

        $used = (int) $map[$resource]['used'];
        if ($used >= $limit) {
            return "Batas kapasitas {$map[$resource]['label']} paket Anda ({$limit}) telah tercapai.";
        }

        return null;
    }

    private function decodeLimits(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    private function resolveSubscriptionStatus(?object $tenant, ?object $subscription): string
    {
        if ($tenant && isset($tenant->status) && in_array(strtolower((string) $tenant->status), ['suspended', 'inactive'], true)) {
            return 'suspended';
        }

        if (!$subscription) {
            return 'active';
        }

        $status = strtolower((string) ($subscription->status ?? 'active'));
        $planCode = strtoupper((string) ($subscription->plan_code ?? 'FREE'));
        if (in_array($status, ['suspended', 'cancelled', 'expired'], true)) {
            return $status;
        }

        if ($planCode === 'FREE' && $status !== 'trial') {
            return 'active';
        }

        $expiryRaw = $status === 'trial'
            ? ($subscription->trial_ends_at ?? $subscription->ends_at ?? null)
            : ($subscription->ends_at ?? null);

        if (!empty($expiryRaw)) {
            $endsAt = Carbon::parse($expiryRaw);
            if ($endsAt->isPast()) {
                if ($status === 'trial') {
                    return 'expired';
                }
                $graceDays = max(0, (int) ($subscription->grace_days ?? self::DEFAULT_GRACE_PERIOD_DAYS));
                $graceEnd = $endsAt->copy()->addDays($graceDays);
                return $graceEnd->isFuture() ? 'grace_period' : 'expired';
            }
        }

        return $status === 'trial' ? 'trial' : 'active';
    }

    private function collectOperationalUsage($db, int $tenantId): array
    {
        $countIfExists = static function (string $table, callable $queryFn) use ($db): int {
            if (!Schema::connection('operational')->hasTable($table)) {
                return 0;
            }
            $query = $db->table($table);
            $queryFn($query);
            return (int) $query->count();
        };

        return [
            'branches' => $countIfExists('branches', fn ($q) => $q->where('tenant_id', $tenantId)->where('status', 'active')->whereNull('deleted_at')),
            'warehouses' => $countIfExists('warehouses', fn ($q) => $q->where('tenant_id', $tenantId)->where('status', 'active')->whereNull('deleted_at')),
            'users' => $countIfExists('tenant_users', fn ($q) => $q->where('tenant_id', $tenantId)->where('membership_status', 'active')),
            'products' => $countIfExists('products', fn ($q) => $q->where('tenant_id', $tenantId)->where('is_active', true)->whereNull('deleted_at')),
            'transactions_this_month' => $countIfExists('sales', fn ($q) => $q->where('tenant_id', $tenantId)
                ->where('status', '!=', 'voided')
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)),
        ];
    }
}
