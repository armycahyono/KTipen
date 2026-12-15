<?php

namespace App\Modules\SaaS\Application\Services;

use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\Tenant;
use App\Modules\SaaS\Domain\Models\TenantSubscription;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SubscriptionService
{
    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {}

    public function listAvailablePlans(): Collection
    {
        return SubscriptionPlan::on('platform')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'description', 'price_monthly', 'price_yearly', 'limits', 'sort_order']);
    }

    public function getPlanByCode(string $code): SubscriptionPlan
    {
        return SubscriptionPlan::on('platform')
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();
    }

    public function getTenantSubscriptionSummary(int $tenantId): array
    {
        /** @var Tenant|null $tenant */
        $tenant = Tenant::on('platform')->find($tenantId);
        /** @var TenantSubscription|null $sub */
        $sub = TenantSubscription::on('platform')
            ->with('plan')
            ->where('tenant_id', $tenantId)
            ->latest('id')
            ->first();

        $planCode = strtoupper((string) ($sub?->plan?->code ?? 'FREE'));
        $effectiveStatus = $this->resolveEffectiveStatus($tenant, $sub, $planCode);
        $quotas = $this->entitlementService->getQuotasSummary($tenantId);

        return [
            'tenant_id' => $tenantId,
            'plan' => [
                'id' => $sub?->plan?->id,
                'code' => $planCode,
                'name' => $sub?->plan?->name ?? 'FREE',
                'price_monthly' => $sub?->plan?->price_monthly,
                'price_yearly' => $sub?->plan?->price_yearly,
                'limits' => $sub?->plan?->limits ?? [],
            ],
            'billing_cycle' => $sub?->billing_cycle ?? 'free',
            'status' => $effectiveStatus,
            'is_free_permanent' => $planCode === 'FREE' && $effectiveStatus === 'active',
            'is_operational_allowed' => in_array($effectiveStatus, ['active', 'trial', 'grace_period'], true),
            'starts_at' => $sub?->starts_at?->toIso8601String(),
            'ends_at' => $sub?->ends_at?->toIso8601String(),
            'trial_ends_at' => $sub?->trial_ends_at?->toIso8601String(),
            'grace_days' => (int) ($sub?->grace_days ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS),
            'capacities' => $quotas,
        ];
    }

    public function checkCapacity(int $tenantId, string $resource): array
    {
        $error = $this->entitlementService->checkQuota($tenantId, $resource);
        $quotas = $this->entitlementService->getQuotasSummary($tenantId);

        return [
            'allowed' => $error === null,
            'message' => $error,
            'resource' => $resource,
            'capacity' => $quotas[$resource] ?? null,
        ];
    }

    private function resolveEffectiveStatus(?Tenant $tenant, ?TenantSubscription $sub, string $planCode): string
    {
        if ($tenant && in_array(strtolower((string) $tenant->status), ['suspended', 'inactive'], true)) {
            return 'suspended';
        }

        if (!$sub) {
            return 'active';
        }

        $rawStatus = strtolower((string) $sub->status);
        if (in_array($rawStatus, ['suspended', 'cancelled', 'expired'], true)) {
            return $rawStatus;
        }

        // Paket FREE bersifat permanen dan tidak pernah terkunci oleh kedaluwarsa trial
        if ($planCode === 'FREE' && $rawStatus !== 'trial') {
            return 'active';
        }

        $expiry = $rawStatus === 'trial' ? ($sub->trial_ends_at ?? $sub->ends_at) : $sub->ends_at;
        if ($expiry instanceof Carbon && $expiry->isPast()) {
            $graceDays = max(0, (int) ($sub->grace_days ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS));
            if ($rawStatus !== 'trial' && $graceDays > 0 && $expiry->copy()->addDays($graceDays)->isFuture()) {
                return 'grace_period';
            }

            return 'expired';
        }

        return $rawStatus === 'trial' ? 'trial' : 'active';
    }
}
