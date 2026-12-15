<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class TenantSubscriptionPortalController extends Controller
{
    public function __construct(
        protected TenantEntitlementService $entitlementService,
        protected SubscriptionBillingService $billingService
    ) {
    }

    private function ensureBillingAccess(Request $request): ?JsonResponse
    {
        if (!PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin'])) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Owner atau Admin Toko yang memiliki izin mengelola langganan dan add-on.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_BILLING_ACTION'
            );
        }

        return null;
    }

    private function resolveTenantId(Request $request): int
    {
        $tenantId = (int) ($request->attributes->get('tenant_id') ?? $request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        return $tenantId;
    }

    public function overview(Request $request): JsonResponse
    {
        if ($err = $this->ensureBillingAccess($request)) {
            return $err;
        }

        $tenantId = $this->resolveTenantId($request);
        $effective = $this->entitlementService->getEffectiveEntitlements($tenantId);
        $details = $this->entitlementService->getEntitlementDetails($tenantId);

        $allTenantAddons = Schema::hasTable('tenant_addons')
            ? DB::table('tenant_addons as ta')
                ->join('addon_products as ap', 'ap.id', '=', 'ta.addon_product_id')
                ->leftJoin('saas_invoices as inv', 'inv.id', '=', 'ta.saas_invoice_id')
                ->where('ta.tenant_id', $tenantId)
                ->orderByDesc('ta.id')
                ->select(
                    'ta.*',
                    'ap.addon_code',
                    'ap.name as addon_name',
                    'ap.addon_type',
                    'ap.unit',
                    'inv.invoice_number'
                )
                ->get()
                ->map(function ($row) {
                    $expiresAt = $row->expires_at ? Carbon::parse($row->expires_at) : null;
                    $isExpired = $row->status === 'expired' || ($row->status === 'active' && $expiresAt && $expiresAt->isPast());
                    $isExpiringSoon = !$isExpired && $row->status === 'active' && $expiresAt && $expiresAt->diffInDays(now(), false) >= -7;

                    $bucket = match (true) {
                        $row->status === 'suspended' => 'suspended',
                        $isExpired => 'expired',
                        $isExpiringSoon => 'expiring_soon',
                        $row->status === 'active' => 'active',
                        default => $row->status,
                    };

                    return [
                        'id' => (int) $row->id,
                        'addon_product_id' => (int) $row->addon_product_id,
                        'addon_code' => $row->addon_code,
                        'addon_name' => $row->addon_name,
                        'addon_type' => $row->addon_type,
                        'unit' => $row->unit,
                        'quantity' => (int) $row->quantity,
                        'status' => $isExpired ? 'expired' : $row->status,
                        'group' => $bucket,
                        'starts_at' => $row->starts_at,
                        'expires_at' => $row->expires_at,
                        'invoice_number' => $row->invoice_number,
                    ];
                })
            : collect();

        $unpaidInvoicesCount = DB::table('saas_invoices')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['unpaid', 'pending_verification'])
            ->count();

        $lastInvoice = DB::table('saas_invoices')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->select('id', 'invoice_number', 'purchase_type', 'status', 'total_payable', 'due_date', 'paid_at')
            ->first();

        $warnings = [];
        if ($effective['lifecycle_state'] === 'grace_period') {
            $warnings[] = [
                'level' => 'danger',
                'code' => 'WARN_GRACE_PERIOD',
                'message' => 'Langganan Anda sedang berada dalam masa tenggang (grace period). Segera perpanjang agar akses fitur tidak terhenti.',
            ];
        } elseif ($effective['lifecycle_state'] === 'suspended') {
            $warnings[] = [
                'level' => 'danger',
                'code' => 'WARN_SUSPENDED',
                'message' => 'Masa langganan telah berakhir. Fitur berbayar dibatasi hingga perpanjangan dilunasi.',
            ];
        } elseif ($effective['days_remaining'] !== null && $effective['days_remaining'] <= 7) {
            $warnings[] = [
                'level' => 'warning',
                'code' => 'WARN_SUBSCRIPTION_EXPIRING',
                'message' => "Paket langganan Anda akan berakhir dalam {$effective['days_remaining']} hari.",
            ];
        }

        if ($unpaidInvoicesCount > 0) {
            $warnings[] = [
                'level' => 'warning',
                'code' => 'WARN_UNPAID_INVOICE',
                'message' => "Terdapat {$unpaidInvoicesCount} tagihan yang belum lunas / menunggu verifikasi.",
            ];
        }

        $expiringAddons = $allTenantAddons->where('group', 'expiring_soon')->count();
        $expiredAddons = $allTenantAddons->where('group', 'expired')->count();
        if ($expiringAddons > 0) {
            $warnings[] = [
                'level' => 'warning',
                'code' => 'WARN_ADDON_EXPIRING',
                'message' => "Ada {$expiringAddons} add-on aktif yang akan segera berakhir.",
            ];
        }
        if ($expiredAddons > 0) {
            $warnings[] = [
                'level' => 'info',
                'code' => 'WARN_ADDON_EXPIRED',
                'message' => "Terdapat {$expiredAddons} add-on yang sudah berakhir masa berlakunya.",
            ];
        }

        $activeFunctionalCount = $allTenantAddons->whereIn('group', ['active', 'expiring_soon'])->where('addon_type', 'functional')->count();
        $activeCapacityCount = $allTenantAddons->whereIn('group', ['active', 'expiring_soon'])->where('addon_type', 'capacity')->count();

        return ApiResponse::success([
            'effective' => $effective,
            'details' => $details,
            'tenant_addons' => $allTenantAddons->values()->all(),
            'summary_counts' => [
                'active_functional_addons' => $activeFunctionalCount,
                'active_capacity_addons' => $activeCapacityCount,
                'unpaid_invoices' => $unpaidInvoicesCount,
            ],
            'last_invoice' => $lastInvoice,
            'warnings' => $warnings,
        ], 'Ringkasan portal langganan dan add-on tenant.');
    }

    public function addons(Request $request): JsonResponse
    {
        if ($err = $this->ensureBillingAccess($request)) {
            return $err;
        }

        $tenantId = $this->resolveTenantId($request);
        $quotasSummary = $this->entitlementService->getQuotasSummary($tenantId);
        $entitlementDetails = $this->entitlementService->getEntitlementDetails($tenantId);

        $sub = DB::table('tenant_subscriptions')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->first();

        $hasActiveEnd = $sub
            && in_array($sub->status, ['active', 'trial'], true)
            && $sub->end_date
            && Carbon::parse($sub->end_date)->isFuture();

        $cycle = ($sub?->billing_cycle === 'yearly') ? 'yearly' : 'monthly';
        $proration = $this->billingService->calculateAddonProration(
            tenantId: $tenantId,
            billingCycle: $cycle,
            durationMonths: $cycle === 'yearly' ? 12 : 1,
            targetEndDate: $hasActiveEnd ? Carbon::parse($sub->end_date) : null
        );

        $activeAddonIds = Schema::hasTable('tenant_addons')
            ? DB::table('tenant_addons')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
                })
                ->pluck('addon_product_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $catalog = AddonProduct::with(['features', 'entitlements', 'dependencies.requiredAddon'])
            ->orderBy('addon_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (AddonProduct $addon) use ($activeAddonIds, $quotasSummary, $tenantId, $entitlementDetails) {
                $isCapacity = $addon->addon_type === AddonProduct::TYPE_CAPACITY;
                $quotaEnt = $addon->entitlements->firstWhere('entitlement_type', 'quota');
                $quotaKey = $quotaEnt?->entitlement_key;
                $meteringReady = $isCapacity ? !empty($quotasSummary[$quotaKey]['metering_ready']) : true;
                $featuresReady = !$isCapacity
                    ? $addon->features->isNotEmpty() && $addon->features->every(fn ($f) => (bool) $f->is_active && $f->feature_type !== 'future')
                    : true;

                $requires = $addon->dependencies->where('dependency_type', 'requires');
                $missingDeps = $requires->filter(fn ($d) => !in_array((int) $d->required_addon_product_id, $activeAddonIds, true))
                    ->map(fn ($d) => [
                        'addon_code' => $d->requiredAddon?->addon_code,
                        'addon_name' => $d->requiredAddon?->name,
                    ])
                    ->values()
                    ->all();

                $isReadyAndSellable = (bool) $addon->is_active && (bool) ($addon->is_sellable ?? false)
                    && ($isCapacity ? $meteringReady : $featuresReady);

                $functionalEligibility = !$isCapacity
                    ? $this->billingService->evaluateFunctionalAddonPurchaseEligibility(
                        tenantId: $tenantId,
                        addon: $addon,
                        activeAddonIds: $activeAddonIds,
                        entitlementDetails: $entitlementDetails
                    )
                    : [
                        'can_purchase' => true,
                        'already_active' => in_array((int) $addon->id, $activeAddonIds, true),
                        'already_covered_by_plan' => false,
                        'already_covered_by_other_addon' => false,
                        'partially_covered' => false,
                        'error_code' => null,
                        'reason' => null,
                    ];

                $unavailableReason = null;
                if (!$isReadyAndSellable) {
                    $unavailableReason = 'Belum tersedia untuk pembelian saat ini.';
                } elseif (!$functionalEligibility['can_purchase']) {
                    $unavailableReason = $functionalEligibility['reason'];
                } elseif (!empty($missingDeps)) {
                    $reqNames = implode(', ', array_map(fn ($d) => $d['addon_code'], $missingDeps));
                    $unavailableReason = "Membutuhkan {$reqNames} aktif terlebih dahulu.";
                }

                $canPurchase = $isReadyAndSellable && $functionalEligibility['can_purchase'] && empty($missingDeps);

                return [
                    'id' => (int) $addon->id,
                    'addon_code' => $addon->addon_code,
                    'name' => $addon->name,
                    'description' => $addon->description,
                    'addon_type' => $addon->addon_type,
                    'unit' => $addon->unit,
                    'price_monthly' => (float) ($addon->price_monthly ?? 0),
                    'price_yearly' => (float) ($addon->price_yearly ?? 0),
                    'is_active' => (bool) $addon->is_active,
                    'is_sellable' => (bool) ($addon->is_sellable ?? false),
                    'implementation_ready' => $isCapacity ? $meteringReady : $featuresReady,
                    'can_purchase' => $canPurchase,
                    'unavailable_reason' => $unavailableReason,
                    'purchase_block_reason' => $canPurchase ? null : $unavailableReason,
                    'already_active' => (bool) $functionalEligibility['already_active'],
                    'already_covered_by_plan' => (bool) $functionalEligibility['already_covered_by_plan'],
                    'already_covered_by_other_addon' => (bool) $functionalEligibility['already_covered_by_other_addon'],
                    'capacity_increment' => $quotaEnt ? (float) $quotaEnt->entitlement_value : null,
                    'features' => $addon->features->map(fn ($f) => [
                        'name' => $f->name,
                        'description' => $f->description,
                    ])->values()->all(),
                    'required_addons' => $requires->map(fn ($d) => [
                        'addon_code' => $d->requiredAddon?->addon_code,
                        'addon_name' => $d->requiredAddon?->name,
                        'satisfied' => in_array((int) $d->required_addon_product_id, $activeAddonIds, true),
                    ])->values()->all(),
                ];
            });

        return ApiResponse::success([
            'functional_addons' => $catalog->where('addon_type', 'functional')->values()->all(),
            'capacity_addons' => $catalog->where('addon_type', 'capacity')->values()->all(),
            'proration' => [
                'is_prorated' => $proration['is_prorated'],
                'proration_factor' => $proration['proration_factor'],
                'period_start' => $proration['period_start']->toDateTimeString(),
                'period_end' => $proration['period_end']->toDateTimeString(),
                'default_cycle' => $cycle,
            ],
        ], 'Katalog Add-on SalamPOS.');
    }

    public function quoteAddonPurchase(Request $request): JsonResponse
    {
        if ($err = $this->ensureBillingAccess($request)) {
            return $err;
        }

        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'addon_code' => ['required', 'string', 'max:50'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
        ]);

        $addon = AddonProduct::where('addon_code', strtoupper(trim($validated['addon_code'])))->first();
        if (!$addon || !$addon->is_active || !($addon->is_sellable ?? false)) {
            return ApiResponse::error(
                title: 'Add-on Tidak Tersedia',
                message: 'Add-on yang dipilih tidak aktif atau belum tersedia untuk pembelian.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_ADDON_NOT_SELLABLE'
            );
        }

        if ($addon->addon_type === AddonProduct::TYPE_FUNCTIONAL) {
            $activeAddonIds = Schema::hasTable('tenant_addons')
                ? DB::table('tenant_addons')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
                    })
                    ->pluck('addon_product_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [];

            $eligibility = $this->billingService->evaluateFunctionalAddonPurchaseEligibility(
                tenantId: $tenantId,
                addon: $addon,
                activeAddonIds: $activeAddonIds
            );

            if (!$eligibility['can_purchase']) {
                return ApiResponse::error(
                    title: 'Add-on Tidak Dapat Dibeli',
                    message: $eligibility['reason'],
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: $eligibility['error_code'] ?? 'ERR_ADDON_NOT_ELIGIBLE'
                );
            }
        }

        $qty = $addon->addon_type === AddonProduct::TYPE_FUNCTIONAL ? 1 : max(1, (int) ($validated['quantity'] ?? 1));
        $cycle = $validated['billing_cycle'];
        $durationMonths = $cycle === 'yearly' ? 12 : 1;

        $sub = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->orderByDesc('id')->first();
        $hasActiveEnd = $sub
            && in_array($sub->status, ['active', 'trial'], true)
            && $sub->end_date
            && Carbon::parse($sub->end_date)->isFuture();

        $proration = $this->billingService->calculateAddonProration(
            tenantId: $tenantId,
            billingCycle: $cycle,
            durationMonths: $durationMonths,
            targetEndDate: $hasActiveEnd ? Carbon::parse($sub->end_date) : null
        );

        $unitPrice = $cycle === 'yearly'
            ? ((float) $addon->price_yearly > 0 ? (float) $addon->price_yearly : (float) $addon->price_monthly * 12)
            : (float) $addon->price_monthly;
        $total = round($unitPrice * $qty * $proration['proration_factor']);

        return ApiResponse::success([
            'addon_code' => $addon->addon_code,
            'addon_name' => $addon->name,
            'addon_type' => $addon->addon_type,
            'billing_cycle' => $cycle,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'proration_factor' => $proration['proration_factor'],
            'is_prorated' => $proration['is_prorated'],
            'period_start' => $proration['period_start']->toDateTimeString(),
            'period_end' => $proration['period_end']->toDateTimeString(),
            'estimated_total' => $total,
        ], 'Simulasi harga add-on dari backend.');
    }
}
