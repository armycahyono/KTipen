<?php

namespace App\Modules\Platform\Application\Services;

use App\Modules\Platform\Domain\Models\PlatformUser;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class PlatformTenantService
{
    public function __construct(
        protected PlatformAuthService $authService
    ) {}

    public function ensureCanManageTenants(PlatformUser $admin): void
    {
        if (!in_array(strtolower((string) $admin->role), ['super_admin', 'platform_admin'], true)) {
            throw new AccessDeniedHttpException('Peran platform Anda tidak memiliki izin mengelola status tenant.');
        }
    }

    public function listTenants(?string $search = null, ?string $status = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = Tenant::on('platform')
            ->with(['latestSubscription.plan'])
            ->whereNull('deleted_at');

        if ($status !== null && trim($status) !== '') {
            $query->where('status', strtolower(trim($status)));
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('tenant_code', 'like', $term)
                    ->orWhere('owner_email', 'like', $term);
            });
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function getTenantDetail(int $tenantId): array
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::on('platform')
            ->with(['latestSubscription.plan', 'subscriptions.plan'])
            ->findOrFail($tenantId);

        // Ambil ringkasan operasional secara terpisah (bukan transaksi lintas DB) & tangani kegagalan dengan aman
        $operationalSummary = null;
        try {
            $opDb = DB::connection('operational');
            $operationalSummary = [
                'branches_count' => (int) $opDb->table('branches')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
                'warehouses_count' => (int) $opDb->table('warehouses')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
                'users_count' => (int) $opDb->table('tenant_users')->where('tenant_id', $tenantId)->where('membership_status', 'active')->count(),
                'products_count' => (int) $opDb->table('products')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
            ];
        } catch (\Throwable) {
            $operationalSummary = ['unavailable' => true];
        }

        return [
            'tenant' => $tenant,
            'subscription' => $tenant->latestSubscription,
            'operational_summary' => $operationalSummary,
        ];
    }

    public function updateStatus(
        PlatformUser $admin,
        int $tenantId,
        string $newStatus,
        string $actionCode,
        ?string $reason = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): Tenant {
        $this->ensureCanManageTenants($admin);

        /** @var Tenant $tenant */
        $tenant = Tenant::on('platform')->findOrFail($tenantId);
        $oldStatus = (string) $tenant->status;

        $tenant->status = $newStatus;
        $tenant->save();

        $this->authService->recordAudit(
            platformUserId: $admin->id,
            tenantId: $tenant->id,
            module: 'tenants',
            action: $actionCode,
            severity: $newStatus === 'suspended' ? 'critical' : 'important',
            subjectType: 'Tenant',
            subjectId: $tenant->id,
            description: $reason ?: "Status tenant {$tenant->name} diubah dari {$oldStatus} ke {$newStatus}.",
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus, 'reason' => $reason],
            ip: $ip,
            userAgent: $userAgent
        );

        return $tenant->fresh(['latestSubscription.plan']);
    }

    public function listAuditLogs(?int $tenantId = null, int $perPage = 30): LengthAwarePaginator
    {
        $query = DB::connection('platform')->table('platform_audit_logs as pal')
            ->leftJoin('platform_users as pu', 'pu.id', '=', 'pal.platform_user_id')
            ->select('pal.*', 'pu.name as platform_user_name', 'pu.email as platform_user_email');

        if ($tenantId !== null) {
            $query->where('pal.tenant_id', $tenantId);
        }

        return $query->orderByDesc('pal.id')->paginate($perPage);
    }

    public function listPlans(): \Illuminate\Support\Collection
    {
        return SubscriptionPlan::on('platform')->orderBy('sort_order')->get();
    }

    public function updatePlan(PlatformUser $admin, int $planId, array $data, ?string $ip = null, ?string $userAgent = null): SubscriptionPlan
    {
        $this->ensureCanManageTenants($admin);

        /** @var SubscriptionPlan $plan */
        $plan = SubscriptionPlan::on('platform')->findOrFail($planId);
        $old = $plan->only(['name', 'price_monthly', 'price_yearly', 'limits', 'is_active']);

        $plan->fill(array_intersect_key($data, array_flip([
            'name',
            'description',
            'price_monthly',
            'price_yearly',
            'limits',
            'is_active',
        ])));
        $plan->save();

        $this->authService->recordAudit(
            platformUserId: $admin->id,
            tenantId: null,
            module: 'plans',
            action: 'PLATFORM_PLAN_UPDATED',
            severity: 'important',
            subjectType: 'SubscriptionPlan',
            subjectId: $plan->id,
            description: "Konfigurasi paket {$plan->code} diperbarui.",
            oldValues: $old,
            newValues: $plan->only(['name', 'price_monthly', 'price_yearly', 'limits', 'is_active']),
            ip: $ip,
            userAgent: $userAgent
        );

        return $plan;
    }
}
