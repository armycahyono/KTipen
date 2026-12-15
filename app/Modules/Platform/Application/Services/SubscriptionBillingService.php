<?php

namespace App\Modules\Platform\Application\Services;

use App\Core\Api\ApiResponse;
use App\Modules\Platform\Http\Controllers\PlatformFinanceController;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SubscriptionBillingService
{
    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {
    }

    /**
     * Terbitkan invoice untuk pembelian atau perpanjangan Subscription Plan (opsional dengan legacy/active add-on).
     */
    public function createSubscriptionInvoice(
        int $tenantId,
        int $planId,
        int $months,
        string $paymentMode = 'manual_transfer',
        ?string $paymentChannel = null,
        ?string $notes = null,
        array $legacyAddons = [],
        array $addonPricingConfig = [],
        bool $renewActiveAddons = false,
        float $discountAmount = 0.0,
        float $taxRate = 0.0
    ): object {
        $plan = DB::table('subscription_plans')->where('id', $planId)->first();
        if (!$plan || !(bool) $plan->is_active) {
            throw ValidationException::withMessages([
                'subscription_plan_id' => ['Paket langganan tidak ditemukan atau tidak aktif untuk penjualan.'],
            ]);
        }

        $isAvailableForNew = property_exists($plan, 'is_available_for_new') ? (bool) $plan->is_available_for_new : true;
        if (!$isAvailableForNew) {
            $isExistingSubscriber = DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('subscription_plan_id', $plan->id)
                ->whereIn('status', ['active', 'trial'])
                ->exists();

            if (!$isExistingSubscriber) {
                throw ValidationException::withMessages([
                    'subscription_plan_id' => ['Paket langganan ini sudah tidak tersedia untuk pembelian baru.'],
                ]);
            }
        }

        return DB::transaction(function () use (
            $tenantId,
            $plan,
            $months,
            $paymentMode,
            $paymentChannel,
            $notes,
            $legacyAddons,
            $addonPricingConfig,
            $renewActiveAddons,
            $discountAmount,
            $taxRate
        ) {
            $ents = DB::table('plan_entitlements')
                ->where('subscription_plan_id', $plan->id)
                ->pluck('entitlement_value', 'entitlement_key');

            $planAmount = $this->calculateTierPrice(
                (float) $plan->price_monthly,
                (float) $plan->price_yearly,
                $months,
                $ents['billing_tiers'] ?? null
            );

            $sub = DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->first();

            $isSameActivePlan = $sub
                && (int) $sub->subscription_plan_id === (int) $plan->id
                && $sub->status === 'active'
                && $sub->end_date
                && Carbon::parse($sub->end_date)->isFuture();

            $currentPlan = $sub ? DB::table('subscription_plans')->where('id', $sub->subscription_plan_id)->first() : null;
            $isActivePaidOtherPlan = $sub
                && $currentPlan
                && (int) $sub->subscription_plan_id !== (int) $plan->id
                && $sub->status === 'active'
                && $sub->end_date
                && Carbon::parse($sub->end_date)->isFuture()
                && (float) $currentPlan->price_monthly > 0;

            $isUpgrade = $isActivePaidOtherPlan && (float) $plan->price_monthly > (float) $currentPlan->price_monthly;
            $isDowngrade = $isActivePaidOtherPlan && (float) $plan->price_monthly > 0 && (float) $plan->price_monthly < (float) $currentPlan->price_monthly;

            $prorationCredit = 0.0;
            $remainingDays = 0;
            if ($isUpgrade) {
                $remainingDays = max(0, (int) now()->startOfDay()->diffInDays(Carbon::parse($sub->end_date)->startOfDay(), false));
                $startRef = $sub->start_date
                    ? Carbon::parse($sub->start_date)->startOfDay()
                    : Carbon::parse($sub->end_date)->copy()->subMonth()->startOfDay();
                $totalCycleDays = max(1, (int) $startRef->diffInDays(Carbon::parse($sub->end_date)->startOfDay(), false));
                $currentCyclePrice = ($sub->billing_cycle === 'yearly' && (float) $currentPlan->price_yearly > 0)
                    ? (float) $currentPlan->price_yearly
                    : (float) $currentPlan->price_monthly;
                if ($remainingDays > 0 && $currentCyclePrice > 0) {
                    $prorationCredit = round(min($planAmount, $currentCyclePrice * ($remainingDays / $totalCycleDays)), 2);
                }
            }

            $periodStart = ($isSameActivePlan || $isDowngrade) ? Carbon::parse($sub->end_date) : now();
            $periodEnd = $periodStart->copy()->addMonths($months);
            $cycle = $months >= 12 ? 'yearly' : 'monthly';

            $itemsToInsert = [[
                'item_type' => 'plan',
                'reference_id' => (int) $plan->id,
                'product_code' => (string) $plan->code,
                'product_name' => (string) $plan->name,
                'billing_cycle' => $cycle,
                'duration_months' => $months,
                'quantity' => 1,
                'unit_price' => $planAmount,
                'proration_factor' => $isUpgrade && $planAmount > 0 ? round(max(0, ($planAmount - $prorationCredit) / $planAmount), 4) : 1.0,
                'discount_amount' => $prorationCredit,
                'tax_amount' => 0,
                'subtotal' => $planAmount,
                'total' => max(0, $planAmount - $prorationCredit),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'metadata' => json_encode([
                    'is_renewal' => $isSameActivePlan,
                    'is_upgrade' => $isUpgrade,
                    'is_downgrade' => $isDowngrade,
                    'effective_at_period_end' => $isDowngrade,
                    'proration_credit' => $prorationCredit,
                    'remaining_days' => $remainingDays,
                ]),
            ]];

            // Opsional: perpanjang add-on aktif milik tenant agar masa berlakunya selaras dengan periodEnd baru.
            // Kebijakan grandfathered: add-on aktif yang tidak lagi dijual bebas (is_sellable = false) tetap dapat diperpanjang,
            // sedangkan add-on yang sudah kedaluwarsa atau dibatalkan tidak ikut ditagihkan.
            if ($renewActiveAddons && Schema::hasTable('tenant_addons')) {
                $now = now();
                $activeTenantAddons = DB::table('tenant_addons as ta')
                    ->join('addon_products as ap', 'ap.id', '=', 'ta.addon_product_id')
                    ->where('ta.tenant_id', $tenantId)
                    ->where('ta.status', 'active')
                    ->where(function ($q) use ($now) {
                        $q->whereNull('ta.expires_at')
                            ->orWhere('ta.expires_at', '>=', $now);
                    })
                    ->where('ap.is_active', true)
                    ->select('ta.*', 'ap.addon_code', 'ap.name as addon_name', 'ap.addon_type', 'ap.price_monthly', 'ap.price_yearly')
                    ->get();

                foreach ($activeTenantAddons as $ta) {
                    $unitCyclePrice = $this->resolveAddonCyclePrice($ta, $cycle, $months);
                    $qty = max(1, (int) $ta->quantity);
                    $lineTotal = round($unitCyclePrice * $qty);
                    $itemsToInsert[] = [
                        'item_type' => $ta->addon_type === 'capacity' ? 'capacity_addon' : 'functional_addon',
                        'reference_id' => (int) $ta->addon_product_id,
                        'product_code' => (string) $ta->addon_code,
                        'product_name' => (string) $ta->addon_name,
                        'billing_cycle' => $cycle,
                        'duration_months' => $months,
                        'quantity' => $qty,
                        'unit_price' => $unitCyclePrice,
                        'proration_factor' => 1.0,
                        'discount_amount' => 0,
                        'tax_amount' => 0,
                        'subtotal' => $lineTotal,
                        'total' => $lineTotal,
                        'period_start' => $periodStart,
                        'period_end' => $periodEnd,
                        'metadata' => json_encode(['renew_tenant_addon_id' => (int) $ta->id]),
                    ];
                }
            }

            // Kompatibilitas legacy add-on payload (jika dikirim dari UI lama)
            $extraBranches = max(0, (int) ($legacyAddons['addon_branches'] ?? 0));
            $extraCashiers = max(0, (int) ($legacyAddons['addon_cashiers'] ?? 0));
            $extraProductPacks = max(0, (int) ($legacyAddons['addon_product_packs'] ?? 0));
            $addonMonthlyTotal = ($extraBranches * (float) ($addonPricingConfig['branch_monthly'] ?? 0))
                + ($extraCashiers * (float) ($addonPricingConfig['cashier_monthly'] ?? 0))
                + ($extraProductPacks * (float) ($addonPricingConfig['product_500_monthly'] ?? 0));
            $legacyAddonAmount = round($addonMonthlyTotal * $months);

            $addonPayload = ($extraBranches > 0 || $extraCashiers > 0 || $extraProductPacks > 0)
                ? json_encode([
                    'addon_extra_branches' => $extraBranches,
                    'addon_extra_cashiers' => $extraCashiers,
                    'addon_extra_products' => $extraProductPacks * 500,
                    'addon_amount' => $legacyAddonAmount,
                ])
                : null;

            $itemsSubtotal = array_sum(array_column($itemsToInsert, 'subtotal')) + $legacyAddonAmount;
            $prorationDiscount = (float) ($itemsToInsert[0]['discount_amount'] ?? 0);
            $discount = max(0, min($itemsSubtotal, round($discountAmount + $prorationDiscount)));
            $taxable = max(0, $itemsSubtotal - $discount);
            $tax = $taxRate > 0 ? round($taxable * ($taxRate / 100)) : 0.0;
            $amount = $taxable + $tax;

            $uniqueCode = (in_array($paymentMode, ['manual_transfer', 'qris'], true) && $amount > 0)
                ? random_int(101, 499)
                : 0;
            $totalPayable = $amount + $uniqueCode;

            $invoiceId = $this->insertInvoiceHeader(
                tenantId: $tenantId,
                planId: (int) $plan->id,
                purchaseType: count($itemsToInsert) > 1 ? 'mixed' : 'subscription',
                months: $months,
                billingCycle: $cycle,
                subtotalAmount: $itemsSubtotal,
                discountAmount: $discount,
                taxAmount: $tax,
                amount: $amount,
                uniqueCode: $uniqueCode,
                totalPayable: $totalPayable,
                paymentMode: $paymentMode,
                paymentChannel: $paymentChannel,
                notes: $notes,
                addonPayload: $addonPayload
            );

            $this->insertInvoiceItems($invoiceId, $itemsToInsert);

            return DB::table('saas_invoices')->where('id', $invoiceId)->first();
        });
    }

    /**
     * Evaluasi kelayakan pembelian Functional Add-on menggunakan effective entitlement backend (anti double-billing).
     *
     * @param  array<int, int>  $activeAddonIds
     * @return array{
     *   can_purchase: bool,
     *   already_active: bool,
     *   already_covered_by_plan: bool,
     *   already_covered_by_other_addon: bool,
     *   partially_covered: bool,
     *   error_code: ?string,
     *   reason: ?string
     * }
     */
    public function evaluateFunctionalAddonPurchaseEligibility(
        int $tenantId,
        object $addon,
        array $activeAddonIds,
        ?array $entitlementDetails = null
    ): array {
        $addonId = (int) $addon->id;
        $alreadyActive = in_array($addonId, array_map('intval', $activeAddonIds), true);

        if ($alreadyActive) {
            return [
                'can_purchase' => false,
                'already_active' => true,
                'already_covered_by_plan' => false,
                'already_covered_by_other_addon' => false,
                'partially_covered' => false,
                'error_code' => 'ADDON_ALREADY_ACTIVE',
                'reason' => "Add-on {$addon->addon_code} ({$addon->name}) sudah aktif pada toko Anda.",
            ];
        }

        $details = $entitlementDetails ?? $this->entitlementService->getEntitlementDetails($tenantId);
        $featuresMap = $details['features'] ?? [];

        $addonFeatureKeys = DB::table('addon_entitlements as ae')
            ->join('features as f', 'f.id', '=', 'ae.feature_id')
            ->where('ae.addon_product_id', $addonId)
            ->where('ae.entitlement_type', 'feature')
            ->pluck('f.feature_key')
            ->all();

        $totalFeatures = count($addonFeatureKeys);
        $coveredByPlanCount = 0;
        $coveredEnabledCount = 0;

        foreach ($addonFeatureKeys as $featureKey) {
            $meta = $featuresMap[$featureKey] ?? null;
            if (!$meta || empty($meta['enabled'])) {
                continue;
            }

            $coveredEnabledCount++;
            $sourceTypes = collect($meta['sources'] ?? [])->pluck('source')->all();
            if (
                in_array('plan', $sourceTypes, true)
                || in_array('legacy_plan_fallback', $sourceTypes, true)
                || in_array('core', $sourceTypes, true)
            ) {
                $coveredByPlanCount++;
            }
        }

        if ($totalFeatures > 0 && $coveredByPlanCount === $totalFeatures) {
            return [
                'can_purchase' => false,
                'already_active' => false,
                'already_covered_by_plan' => true,
                'already_covered_by_other_addon' => false,
                'partially_covered' => false,
                'error_code' => 'ADDON_ALREADY_INCLUDED_IN_PLAN',
                'reason' => "Seluruh fitur pada {$addon->addon_code} ({$addon->name}) sudah termasuk dalam paket langganan aktif Anda.",
            ];
        }

        if ($totalFeatures > 0 && $coveredEnabledCount === $totalFeatures) {
            return [
                'can_purchase' => false,
                'already_active' => false,
                'already_covered_by_plan' => false,
                'already_covered_by_other_addon' => true,
                'partially_covered' => false,
                'error_code' => 'ADDON_FEATURES_ALREADY_COVERED',
                'reason' => "Seluruh fitur pada {$addon->addon_code} ({$addon->name}) sudah aktif melalui sumber entitlement lain pada toko Anda.",
            ];
        }

        if ($totalFeatures > 0 && $coveredEnabledCount > 0) {
            return [
                'can_purchase' => false,
                'already_active' => false,
                'already_covered_by_plan' => false,
                'already_covered_by_other_addon' => false,
                'partially_covered' => true,
                'error_code' => 'ADDON_PARTIALLY_COVERED_UNSUPPORTED',
                'reason' => "Sebagian fitur pada {$addon->addon_code} ({$addon->name}) sudah tersedia pada paket/entitlement Anda, dan sistem belum mendukung harga parsial.",
            ];
        }

        return [
            'can_purchase' => true,
            'already_active' => false,
            'already_covered_by_plan' => false,
            'already_covered_by_other_addon' => false,
            'partially_covered' => false,
            'error_code' => null,
            'reason' => null,
        ];
    }

    /**
     * Terbitkan invoice pembelian Functional Add-on dan/atau Capacity Add-on tanpa mengganti paket subscription.
     *
     * @param  array<int, array{addon_code?: string, addon_product_id?: int, quantity?: int}>  $requestedItems
     */
    public function createAddonPurchaseInvoice(
        int $tenantId,
        array $requestedItems,
        string $paymentMode = 'manual_transfer',
        ?string $paymentChannel = null,
        ?string $notes = null,
        ?string $billingCycle = null,
        float $discountAmount = 0.0,
        float $taxRate = 0.0
    ): object {
        if (empty($requestedItems)) {
            throw ValidationException::withMessages([
                'items' => ['Minimal satu add-on harus dipilih untuk pembelian.'],
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $requestedItems,
            $paymentMode,
            $paymentChannel,
            $notes,
            $billingCycle,
            $discountAmount,
            $taxRate
        ) {
            $sub = DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->first();

            $entitlementDetails = $this->entitlementService->getEntitlementDetails($tenantId);
            $lifecycleState = $entitlementDetails['lifecycle_state'] ?? 'active';

            if (
                !$sub
                || $lifecycleState === 'suspended'
                || in_array((string) $sub->status, ['cancelled', 'expired', 'suspended'], true)
            ) {
                throw new HttpResponseException(ApiResponse::error(
                    title: 'Langganan Tidak Aktif',
                    message: 'Pembelian add-on memerlukan langganan tenant yang masih aktif atau dalam masa uji coba/tenggang.',
                    statusCode: 422,
                    errorCode: 'SUBSCRIPTION_NOT_ACTIVE',
                    errors: ['items' => ['Langganan tenant tidak aktif untuk pembelian add-on baru.']]
                ));
            }

            $hasActiveEnd = $sub
                && in_array($sub->status, ['active', 'trial'], true)
                && $sub->end_date
                && Carbon::parse($sub->end_date)->isFuture();

            $effectiveCycle = $billingCycle ?? ($sub?->billing_cycle ?: 'monthly');
            $effectiveCycle = $effectiveCycle === 'yearly' ? 'yearly' : 'monthly';
            $durationMonths = $effectiveCycle === 'yearly' ? 12 : 1;

            $proration = $this->calculateAddonProration(
                tenantId: $tenantId,
                billingCycle: $effectiveCycle,
                durationMonths: $durationMonths,
                targetEndDate: $hasActiveEnd ? Carbon::parse($sub->end_date) : null
            );

            $quotasSummary = $this->entitlementService->getQuotasSummary($tenantId);
            $activeAddonIds = DB::table('tenant_addons')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
                })
                ->pluck('addon_product_id')
                ->all();

            // Resolve catalog items first so dependency & anti-double-billing checks can inspect the entire cart
            $resolvedCatalog = [];
            $seenFunctionalAddonIds = [];
            foreach ($requestedItems as $req) {
                $query = DB::table('addon_products');
                if (!empty($req['addon_product_id'])) {
                    $query->where('id', (int) $req['addon_product_id']);
                } else {
                    $query->where('addon_code', strtoupper(trim((string) ($req['addon_code'] ?? ''))));
                }

                $addon = $query->first();
                if (!$addon) {
                    throw ValidationException::withMessages([
                        'items' => ['Add-on tidak ditemukan di katalog.'],
                    ]);
                }

                if (!(bool) $addon->is_active || !(bool) $addon->is_sellable) {
                    throw ValidationException::withMessages([
                        'items' => ["Add-on {$addon->addon_code} ({$addon->name}) belum aktif atau belum tersedia untuk dijual."],
                    ]);
                }

                $qty = max(1, (int) ($req['quantity'] ?? 1));
                if ($addon->addon_type === 'functional') {
                    if ($qty > 1) {
                        throw ValidationException::withMessages([
                            'items' => ["Functional Add-on {$addon->addon_code} hanya dapat dibeli dengan kuantitas 1."],
                        ]);
                    }
                    if (in_array((int) $addon->id, $seenFunctionalAddonIds, true)) {
                        throw new HttpResponseException(ApiResponse::error(
                            title: 'Add-on Duplikat dalam Keranjang',
                            message: "Functional Add-on {$addon->addon_code} hanya dapat dipilih satu kali.",
                            statusCode: 422,
                            errorCode: 'ADDON_ALREADY_ACTIVE',
                            errors: ['items' => ["Functional Add-on {$addon->addon_code} duplikat."]]
                        ));
                    }
                    $seenFunctionalAddonIds[] = (int) $addon->id;

                    $eligibility = $this->evaluateFunctionalAddonPurchaseEligibility(
                        tenantId: $tenantId,
                        addon: $addon,
                        activeAddonIds: $activeAddonIds,
                        entitlementDetails: $entitlementDetails
                    );
                    if (!$eligibility['can_purchase']) {
                        throw new HttpResponseException(ApiResponse::error(
                            title: 'Add-on Tidak Dapat Dibeli',
                            message: $eligibility['reason'],
                            statusCode: 422,
                            errorCode: $eligibility['error_code'],
                            errors: ['items' => [$eligibility['reason']]]
                        ));
                    }
                }

                if ($addon->addon_type === 'capacity') {
                    $quotaEnt = DB::table('addon_entitlements')
                        ->where('addon_product_id', $addon->id)
                        ->where('entitlement_type', 'quota')
                        ->first();
                    $quotaKey = $quotaEnt?->entitlement_key;
                    $isMeteringReady = $quotaKey && !empty($quotasSummary[$quotaKey]['metering_ready']);
                    if (!$isMeteringReady) {
                        throw ValidationException::withMessages([
                            'items' => ["Capacity Add-on {$addon->addon_code} belum memiliki dukungan metering/enforcement yang siap."],
                        ]);
                    }
                }

                $resolvedCatalog[] = ['addon' => $addon, 'quantity' => $qty];
            }

            $cartAddonIds = array_map(fn ($r) => (int) $r['addon']->id, $resolvedCatalog);
            $availableAddonIds = array_unique(array_merge($activeAddonIds, $cartAddonIds));

            foreach ($resolvedCatalog as $entry) {
                $addon = $entry['addon'];
                $reqs = DB::table('addon_dependencies as ad')
                    ->join('addon_products as req', 'req.id', '=', 'ad.required_addon_product_id')
                    ->where('ad.addon_product_id', $addon->id)
                    ->where('ad.dependency_type', 'requires')
                    ->select('req.id', 'req.addon_code', 'req.name')
                    ->get();

                foreach ($reqs as $req) {
                    if (!in_array((int) $req->id, $availableAddonIds, true)) {
                        throw ValidationException::withMessages([
                            'items' => ["Add-on {$addon->addon_code} membutuhkan {$req->addon_code} ({$req->name}) yang aktif."],
                        ]);
                    }
                }
            }

            $itemsToInsert = [];
            foreach ($resolvedCatalog as $entry) {
                $addon = $entry['addon'];
                $qty = $entry['quantity'];
                $unitPrice = $this->resolveAddonCyclePrice($addon, $effectiveCycle, $durationMonths);
                $subtotal = round($unitPrice * $qty * $proration['proration_factor']);

                $itemsToInsert[] = [
                    'item_type' => $addon->addon_type === 'capacity' ? 'capacity_addon' : 'functional_addon',
                    'reference_id' => (int) $addon->id,
                    'product_code' => (string) $addon->addon_code,
                    'product_name' => (string) $addon->name,
                    'billing_cycle' => $proration['is_prorated'] ? 'prorated' : $effectiveCycle,
                    'duration_months' => $durationMonths,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'proration_factor' => $proration['proration_factor'],
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'period_start' => $proration['period_start'],
                    'period_end' => $proration['period_end'],
                    'metadata' => json_encode([
                        'aligned_to_subscription_id' => $sub?->id,
                        'is_prorated' => $proration['is_prorated'],
                    ]),
                ];
            }

            $itemsSubtotal = array_sum(array_column($itemsToInsert, 'subtotal'));
            $discount = max(0, min($itemsSubtotal, round($discountAmount)));
            $taxable = max(0, $itemsSubtotal - $discount);
            $tax = $taxRate > 0 ? round($taxable * ($taxRate / 100)) : 0.0;
            $amount = $taxable + $tax;

            $uniqueCode = (in_array($paymentMode, ['manual_transfer', 'qris'], true) && $amount > 0)
                ? random_int(101, 499)
                : 0;
            $totalPayable = $amount + $uniqueCode;

            $invoiceId = $this->insertInvoiceHeader(
                tenantId: $tenantId,
                planId: null,
                purchaseType: 'addon',
                months: $durationMonths,
                billingCycle: $proration['is_prorated'] ? 'prorated' : $effectiveCycle,
                subtotalAmount: $itemsSubtotal,
                discountAmount: $discount,
                taxAmount: $tax,
                amount: $amount,
                uniqueCode: $uniqueCode,
                totalPayable: $totalPayable,
                paymentMode: $paymentMode,
                paymentChannel: $paymentChannel,
                notes: $notes,
                addonPayload: null
            );

            $this->insertInvoiceItems($invoiceId, $itemsToInsert);

            return DB::table('saas_invoices')->where('id', $invoiceId)->first();
        });
    }

    /**
     * Hitung prorata untuk pembelian add-on di tengah periode subscription.
     *
     * @return array{proration_factor: float, period_start: Carbon, period_end: Carbon, is_prorated: bool}
     */
    public function calculateAddonProration(
        int $tenantId,
        string $billingCycle = 'monthly',
        int $durationMonths = 1,
        ?Carbon $targetEndDate = null
    ): array {
        $now = now();

        if ($targetEndDate !== null && $targetEndDate->isFuture()) {
            $remainingSeconds = max(1, $now->diffInSeconds($targetEndDate, false));
            $remainingDays = (int) ceil($remainingSeconds / 86400);
            $cycleDays = $billingCycle === 'yearly' ? 365 : max(30, $durationMonths * 30);
            $factor = min(1.0, round($remainingDays / $cycleDays, 6));

            return [
                'proration_factor' => $factor,
                'period_start' => $now,
                'period_end' => $targetEndDate->copy(),
                'is_prorated' => $factor < 1.0,
            ];
        }

        return [
            'proration_factor' => 1.0,
            'period_start' => $now,
            'period_end' => $now->copy()->addMonths(max(1, $durationMonths)),
            'is_prorated' => false,
        ];
    }

    /**
     * Lunasi invoice secara atomik dan aktifkan subscription / add-on secara idempoten.
     *
     * @return array{already_paid: bool, invoice: object}
     */
    public function markInvoicePaidAndActivate(int $invoiceId, ?int $verifiedByUserId, ?string $gatewayRef = null): array
    {
        return DB::transaction(function () use ($invoiceId, $verifiedByUserId, $gatewayRef) {
            $invoice = DB::table('saas_invoices')
                ->where('id', $invoiceId)
                ->lockForUpdate()
                ->first();

            if (!$invoice) {
                throw new \RuntimeException("Invoice ID {$invoiceId} tidak ditemukan.");
            }

            if ($invoice->status === 'paid') {
                return ['already_paid' => true, 'invoice' => $invoice];
            }

            if (in_array($invoice->status, ['cancelled', 'expired'], true)) {
                throw new \RuntimeException("Invoice {$invoice->invoice_number} berstatus {$invoice->status} dan tidak dapat dilunasi.");
            }

            DB::table('saas_invoices')->where('id', $invoice->id)->update([
                'status' => 'paid',
                'paid_at' => now(),
                'verified_by_user_id' => $verifiedByUserId,
                'gateway_reference' => $gatewayRef ?? $invoice->gateway_reference,
                'updated_at' => now(),
            ]);

            $items = Schema::hasTable('saas_invoice_items')
                ? DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice->id)->orderBy('id')->get()
                : collect();

            $latestEndDate = now();

            if ($items->isNotEmpty()) {
                foreach ($items as $item) {
                    if ($item->item_type === 'plan' && $item->reference_id) {
                        $latestEndDate = $this->activatePlanFromSnapshot($invoice, (int) $item->reference_id, (int) $item->duration_months);
                    } elseif (in_array($item->item_type, ['functional_addon', 'capacity_addon'], true) && $item->reference_id) {
                        $this->activateAddonFromSnapshot($invoice, $item);
                        if ($item->period_end) {
                            $latestEndDate = Carbon::parse($item->period_end);
                        }
                    }
                }

                // Legacy payload fallback only if there is no catalog addon item in snapshot
                $hasCatalogAddonItem = $items->contains(fn ($i) => in_array($i->item_type, ['functional_addon', 'capacity_addon'], true));
                if (!$hasCatalogAddonItem && !empty($invoice->addon_payload)) {
                    $this->applyLegacyAddonPayload($invoice);
                }
            } else {
                // Full legacy invoice path (pre-Tahap 6F)
                if (!empty($invoice->subscription_plan_id)) {
                    $latestEndDate = $this->activatePlanFromSnapshot($invoice, (int) $invoice->subscription_plan_id, (int) $invoice->duration_months);
                }
                if (!empty($invoice->addon_payload)) {
                    $this->applyLegacyAddonPayload($invoice);
                }
            }

            DB::table('tenants')->where('id', $invoice->tenant_id)->update([
                'status' => 'active',
                'updated_at' => now(),
            ]);

            $freshPaidInvoice = DB::table('saas_invoices')->where('id', $invoice->id)->first();
            if ($freshPaidInvoice) {
                PlatformFinanceController::recordInvoiceIncome($freshPaidInvoice, $verifiedByUserId);
            }

            try {
                DB::table('activity_logs')->insert([
                    'tenant_id' => $invoice->tenant_id,
                    'branch_id' => null,
                    'user_id' => $verifiedByUserId,
                    'module' => 'platform',
                    'action' => 'INVOICE_PAID_VERIFIED',
                    'description' => "Invoice {$invoice->invoice_number} lunas (Rp " . number_format((float) $invoice->total_payable, 0, ',', '.') . "), aktif s/d {$latestEndDate->format('Y-m-d')}.",
                    'subject_type' => 'SaasInvoice',
                    'subject_id' => $invoice->id,
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // ignore logging failure
            }

            return ['already_paid' => false, 'invoice' => $freshPaidInvoice];
        });
    }

    /**
     * Batalkan invoice yang belum dibayar tanpa mengganggu entitlement aktif.
     */
    public function cancelInvoice(int $invoiceId, ?int $tenantId = null, ?string $reason = null): object
    {
        return DB::transaction(function () use ($invoiceId, $tenantId, $reason) {
            $query = DB::table('saas_invoices')->where('id', $invoiceId);
            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }

            $invoice = $query->lockForUpdate()->first();
            if (!$invoice) {
                throw new \RuntimeException("Invoice ID {$invoiceId} tidak ditemukan.");
            }

            if ($invoice->status === 'paid') {
                throw ValidationException::withMessages([
                    'invoice' => ['Invoice yang sudah lunas tidak dapat dibatalkan.'],
                ]);
            }

            if ($invoice->status === 'cancelled') {
                return $invoice;
            }

            DB::table('saas_invoices')->where('id', $invoice->id)->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'rejection_reason' => $reason ?: $invoice->rejection_reason,
                'updated_at' => now(),
            ]);

            return DB::table('saas_invoices')->where('id', $invoice->id)->first();
        });
    }

    /**
     * Proses kedaluwarsa otomatis untuk invoice, add-on, dan subscription tanpa menghapus data tenant.
     *
     * @return array{expired_invoices: int, expired_addons: int, expired_subscriptions: int}
     */
    public function processExpirations(): array
    {
        $now = now();

        $expiredInvoices = DB::table('saas_invoices')
            ->where('status', 'unpaid')
            ->whereNotNull('due_date')
            ->where('due_date', '<', $now)
            ->update([
                'status' => 'expired',
                'updated_at' => $now,
            ]);

        $expiredAddons = Schema::hasTable('tenant_addons')
            ? DB::table('tenant_addons')
                ->where('status', 'active')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $now)
                ->update([
                    'status' => 'expired',
                    'updated_at' => $now,
                ])
            : 0;

        $expiredSubscriptions = 0;
        $trialTransitionedToFree = 0;
        $freePlan = DB::table('subscription_plans')
            ->where('code', 'FREE')
            ->where('is_active', true)
            ->first();

        $candidateSubs = DB::table('tenant_subscriptions as ts')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
            ->leftJoin('plan_entitlements as pe', function ($join) {
                $join->on('pe.subscription_plan_id', '=', 'ts.subscription_plan_id')
                    ->where('pe.entitlement_key', '=', 'grace_period_days');
            })
            ->whereIn('ts.status', ['active', 'trial'])
            ->whereNotNull('ts.end_date')
            ->where('ts.end_date', '<', $now)
            ->select('ts.id', 'ts.tenant_id', 'ts.status', 'ts.end_date', 'sp.code as plan_code', 'pe.entitlement_value as grace_days')
            ->get();

        foreach ($candidateSubs as $sub) {
            $planCode = strtoupper((string) ($sub->plan_code ?? ''));
            if ($planCode === 'FREE') {
                continue;
            }

            $isTrialSub = $sub->status === 'trial' || $planCode === 'TRIAL';

            $scheduledSetting = DB::table('tenant_settings')
                ->where('tenant_id', $sub->tenant_id)
                ->where('setting_key', 'scheduled_plan_change')
                ->first();
            $scheduledPayload = $scheduledSetting ? json_decode((string) $scheduledSetting->setting_value, true) : null;
            $hasDueScheduledDowngrade = !$isTrialSub
                && is_array($scheduledPayload)
                && !empty($scheduledPayload['plan_id'])
                && $now->gte(Carbon::parse($sub->end_date));

            // TRIAL berlangsung tepat sesuai durasi trial (30 hari) tanpa tambahan grace period 7 hari (BF-SAAS-008)
            $graceDays = $isTrialSub
                ? 0
                : max(0, (int) ($sub->grace_days ?? TenantEntitlementService::DEFAULT_GRACE_PERIOD_DAYS));
            $graceEnd = Carbon::parse($sub->end_date)->addDays($graceDays);
            if (!$hasDueScheduledDowngrade && !$now->gt($graceEnd)) {
                continue;
            }

            if ($isTrialSub) {
                DB::transaction(function () use ($sub, $freePlan, $now, &$expiredSubscriptions, &$trialTransitionedToFree) {
                    // Kunci baris tenant terlebih dahulu untuk mencegah race condition dengan upgrade pembayaran paralel (BF-SAAS-008)
                    DB::table('tenants')->where('id', $sub->tenant_id)->lockForUpdate()->first();

                    $locked = DB::table('tenant_subscriptions')
                        ->where('id', $sub->id)
                        ->whereIn('status', ['active', 'trial'])
                        ->lockForUpdate()
                        ->first();

                    if (!$locked) {
                        return;
                    }

                    // Jangan pindahkan ke FREE jika sudah ada langganan berbayar aktif yang lebih baru
                    $hasNewerPaidActive = DB::table('tenant_subscriptions as ts')
                        ->join('subscription_plans as sp', 'sp.id', '=', 'ts.subscription_plan_id')
                        ->where('ts.tenant_id', $sub->tenant_id)
                        ->where('ts.id', '>', $sub->id)
                        ->where('ts.status', 'active')
                        ->whereNotIn('sp.code', ['FREE', 'TRIAL'])
                        ->exists();

                    if ($hasNewerPaidActive) {
                        return;
                    }

                    // Jangan pindahkan ke FREE jika tenant memiliki invoice upgrade/pembayaran yang masih diproses
                    $hasInProgressPayment = Schema::hasTable('saas_invoices') && DB::table('saas_invoices')
                        ->where('tenant_id', $sub->tenant_id)
                        ->where(function ($q) use ($now) {
                            $q->where('status', 'pending_verification')
                                ->orWhere(function ($q2) use ($now) {
                                    $q2->whereIn('status', ['unpaid', 'pending', 'waiting_verification'])
                                        ->where(function ($q3) use ($now) {
                                            $q3->whereNotNull('proof_path')
                                                ->orWhereNull('due_date')
                                                ->orWhere('due_date', '>=', $now);
                                        });
                                });
                        })
                        ->exists();

                    if ($hasInProgressPayment) {
                        return;
                    }

                    $expiredSubscriptions += DB::table('tenant_subscriptions')
                        ->where('id', $sub->id)
                        ->update([
                            'status' => 'expired',
                            'updated_at' => $now,
                        ]);

                    if ($freePlan) {
                        $alreadyFree = DB::table('tenant_subscriptions')
                            ->where('tenant_id', $sub->tenant_id)
                            ->where('subscription_plan_id', $freePlan->id)
                            ->where('status', 'active')
                            ->exists();

                        if (!$alreadyFree) {
                            DB::table('tenant_subscriptions')->insert([
                                'tenant_id' => $sub->tenant_id,
                                'subscription_plan_id' => $freePlan->id,
                                'start_date' => $now,
                                'end_date' => null,
                                'billing_cycle' => 'monthly',
                                'status' => 'active',
                                'auto_renew' => false,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                            $trialTransitionedToFree++;

                            \App\Modules\SaaS\Application\Services\TenantAuditLogger::logPlatform(
                                request: null,
                                tenantId: (int) $sub->tenant_id,
                                action: 'TRIAL_EXPIRED_TO_FREE',
                                description: "Masa percobaan (Trial) tenant #{$sub->tenant_id} telah berakhir; langganan dialihkan otomatis ke paket FREE permanen.",
                                severity: 'important',
                                subjectType: 'TenantSubscription',
                                subjectId: (int) $sub->id
                            );
                        }
                    }
                });
            } else {
                // Jika ada downgrade terjadwal di akhir siklus, aktifkan paket baru saat end_date tercapai (BF-SAAS-007)
                if ($hasDueScheduledDowngrade) {
                    DB::transaction(function () use ($sub, $scheduledPayload, $now, &$expiredSubscriptions) {
                        DB::table('tenants')->where('id', $sub->tenant_id)->lockForUpdate()->first();

                        $expiredSubscriptions += DB::table('tenant_subscriptions')
                            ->where('id', $sub->id)
                            ->whereIn('status', ['active', 'trial'])
                            ->update([
                                'status' => 'expired',
                                'updated_at' => $now,
                            ]);

                        $duration = max(1, (int) ($scheduledPayload['duration_months'] ?? 1));
                        $startAt = Carbon::parse($sub->end_date);
                        $endAt = $startAt->copy()->addMonths($duration);
                        $cycle = $duration >= 12 ? 'yearly' : 'monthly';

                        DB::table('tenant_subscriptions')->insert([
                            'tenant_id' => $sub->tenant_id,
                            'subscription_plan_id' => (int) $scheduledPayload['plan_id'],
                            'start_date' => $startAt,
                            'end_date' => $endAt,
                            'billing_cycle' => $cycle,
                            'status' => 'active',
                            'auto_renew' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                        DB::table('tenant_settings')
                            ->where('tenant_id', $sub->tenant_id)
                            ->where('setting_key', 'scheduled_plan_change')
                            ->delete();
                    });
                } else {
                    // Langganan berbayar yang berakhir menjadi expired (tidak otomatis menjadi FREE)
                    $expiredSubscriptions += DB::table('tenant_subscriptions')
                        ->where('id', $sub->id)
                        ->whereIn('status', ['active', 'trial'])
                        ->update([
                            'status' => 'expired',
                            'updated_at' => $now,
                        ]);
                }
            }
        }

        return [
            'expired_invoices' => $expiredInvoices,
            'expired_addons' => $expiredAddons,
            'expired_subscriptions' => $expiredSubscriptions,
            'trial_transitioned_to_free' => $trialTransitionedToFree,
        ];
    }

    public function calculateTierPrice(float $priceMonthly, float $priceYearly, int $months, ?string $rawTiersJson = null): float
    {
        if ($months === 12) {
            return $priceYearly > 0 ? round($priceYearly) : round($priceMonthly * 12);
        }

        return round($priceMonthly * max(1, $months));
    }

    private function resolveAddonCyclePrice(object $addon, string $cycle, int $months): float
    {
        $monthly = (float) ($addon->price_monthly ?? 0);
        $yearly = (float) ($addon->price_yearly ?? 0);

        if ($cycle === 'yearly') {
            if ($yearly > 0) {
                return round($yearly * max(1, $months / 12));
            }

            return round($monthly * 12);
        }

        return round($monthly * max(1, $months));
    }

    private function insertInvoiceHeader(
        int $tenantId,
        ?int $planId,
        string $purchaseType,
        int $months,
        string $billingCycle,
        float $subtotalAmount,
        float $discountAmount,
        float $taxAmount,
        float $amount,
        int $uniqueCode,
        float $totalPayable,
        string $paymentMode,
        ?string $paymentChannel,
        ?string $notes,
        ?string $addonPayload
    ): int {
        $defaultChannel = match ($paymentMode) {
            'qris' => 'QRIS Statis',
            'payment_gateway' => 'Payment Gateway Otomatis',
            default => 'Transfer Bank Manual',
        };

        $invNumber = 'INV-SUB-' . now()->format('Ym') . '-' . strtoupper(substr(uniqid('', true), -5));

        return (int) DB::table('saas_invoices')->insertGetId([
            'invoice_number' => $invNumber,
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'purchase_type' => $purchaseType,
            'duration_months' => $months,
            'billing_cycle' => $billingCycle,
            'subtotal_amount' => $subtotalAmount,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'amount' => $amount,
            'unique_code' => $uniqueCode,
            'total_payable' => $totalPayable,
            'payment_mode' => $paymentMode,
            'payment_channel' => $paymentChannel ?: $defaultChannel,
            'status' => 'unpaid',
            'due_date' => now()->addDays(3),
            'notes' => $notes,
            'addon_payload' => $addonPayload,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertInvoiceItems(int $invoiceId, array $items): void
    {
        if (!Schema::hasTable('saas_invoice_items') || empty($items)) {
            return;
        }

        $now = now();
        $rows = array_map(fn ($item) => array_merge($item, [
            'saas_invoice_id' => $invoiceId,
            'created_at' => $now,
            'updated_at' => $now,
        ]), $items);

        DB::table('saas_invoice_items')->insert($rows);
    }

    private function activatePlanFromSnapshot(object $invoice, int $planId, int $durationMonths): Carbon
    {
        $sub = DB::table('tenant_subscriptions')
            ->where('tenant_id', $invoice->tenant_id)
            ->orderByDesc('id')
            ->first();

        $isSamePlan = $sub && (int) $sub->subscription_plan_id === $planId;
        $isSameActivePlan = $isSamePlan
            && $sub->status === 'active'
            && $sub->end_date
            && Carbon::parse($sub->end_date)->isFuture();

        $baseDate = $isSameActivePlan ? Carbon::parse($sub->end_date) : now();
        $newEndDate = $baseDate->copy()->addMonths(max(1, $durationMonths));
        $cycle = $durationMonths >= 12 ? 'yearly' : 'monthly';

        if ($isSamePlan) {
            // Perpanjangan / re-aktivasi pada paket yang sama: perbarui baris existing agar tidak ada duplikasi
            DB::table('tenant_subscriptions')->where('id', $sub->id)->update([
                'billing_cycle' => $cycle,
                'status' => 'active',
                'end_date' => $newEndDate,
                'auto_renew' => true,
                'updated_at' => now(),
            ]);
        } else {
            // Perpindahan paket: cek apakah ini downgrade dari paket berbayar aktif (BF-SAAS-007)
            $currentPlan = $sub ? DB::table('subscription_plans')->where('id', $sub->subscription_plan_id)->first() : null;
            $targetPlan = DB::table('subscription_plans')->where('id', $planId)->first();
            $isScheduledDowngrade = $sub
                && $currentPlan
                && $targetPlan
                && $sub->status === 'active'
                && $sub->end_date
                && Carbon::parse($sub->end_date)->isFuture()
                && (float) $currentPlan->price_monthly > 0
                && (float) $targetPlan->price_monthly > 0
                && (float) $targetPlan->price_monthly < (float) $currentPlan->price_monthly;

            if ($isScheduledDowngrade) {
                $scheduledEnd = Carbon::parse($sub->end_date)->copy()->addMonths(max(1, $durationMonths));
                DB::table('tenant_settings')->updateOrInsert(
                    ['tenant_id' => $invoice->tenant_id, 'setting_key' => 'scheduled_plan_change'],
                    [
                        'setting_value' => json_encode([
                            'plan_id' => $planId,
                            'plan_code' => $targetPlan->code,
                            'duration_months' => max(1, $durationMonths),
                            'effective_at' => Carbon::parse($sub->end_date)->toIso8601String(),
                            'invoice_id' => $invoice->id,
                        ]),
                        'setting_type' => 'json',
                        'is_encrypted' => false,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                return $scheduledEnd;
            }

            // Tutup subscription aktif/trial sebelumnya sebagai expired agar riwayat tetap utuh
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $invoice->tenant_id)
                ->whereIn('status', ['active', 'trial'])
                ->update([
                    'status' => 'expired',
                    'updated_at' => now(),
                ]);

            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $invoice->tenant_id,
                'subscription_plan_id' => $planId,
                'start_date' => now(),
                'end_date' => $newEndDate,
                'billing_cycle' => $cycle,
                'status' => 'active',
                'auto_renew' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tenant_settings')
                ->where('tenant_id', $invoice->tenant_id)
                ->where('setting_key', 'scheduled_plan_change')
                ->delete();
        }

        return $newEndDate;
    }

    private function activateAddonFromSnapshot(object $invoice, object $item): void
    {
        if (!Schema::hasTable('tenant_addons')) {
            return;
        }

        $addonProductId = (int) $item->reference_id;

        // Idempotency guard: jangan buat aktivasi ganda untuk invoice + add-on yang sama
        $alreadyActivated = DB::table('tenant_addons')
            ->where('tenant_id', $invoice->tenant_id)
            ->where('saas_invoice_id', $invoice->id)
            ->where('addon_product_id', $addonProductId)
            ->exists();

        if ($alreadyActivated) {
            return;
        }

        $meta = $item->metadata ? json_decode((string) $item->metadata, true) : [];
        $renewTenantAddonId = !empty($meta['renew_tenant_addon_id']) ? (int) $meta['renew_tenant_addon_id'] : null;

        if ($renewTenantAddonId) {
            DB::table('tenant_addons')
                ->where('id', $renewTenantAddonId)
                ->where('tenant_id', $invoice->tenant_id)
                ->update([
                    'saas_invoice_id' => $invoice->id,
                    'status' => 'active',
                    'expires_at' => $item->period_end,
                    'updated_at' => now(),
                ]);

            return;
        }

        DB::table('tenant_addons')->insert([
            'tenant_id' => $invoice->tenant_id,
            'addon_product_id' => $addonProductId,
            'saas_invoice_id' => $invoice->id,
            'quantity' => max(1, (int) $item->quantity),
            'status' => 'active',
            'starts_at' => $item->period_start ?? now(),
            'expires_at' => $item->period_end,
            'notes' => "Activated via invoice {$invoice->invoice_number}",
            'metadata' => json_encode([
                'invoice_number' => $invoice->invoice_number,
                'proration_factor' => (float) $item->proration_factor,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function applyLegacyAddonPayload(object $invoice): void
    {
        $addons = json_decode((string) $invoice->addon_payload, true);
        if (!is_array($addons)) {
            return;
        }

        foreach (['addon_extra_branches', 'addon_extra_cashiers', 'addon_extra_products'] as $key) {
            if (!array_key_exists($key, $addons)) {
                continue;
            }

            $val = max(0, (int) $addons[$key]);
            $exists = DB::table('tenant_settings')
                ->where('tenant_id', $invoice->tenant_id)
                ->where('setting_key', $key)
                ->exists();

            if ($exists) {
                DB::table('tenant_settings')
                    ->where('tenant_id', $invoice->tenant_id)
                    ->where('setting_key', $key)
                    ->update(['setting_value' => (string) $val, 'updated_at' => now()]);
            } else {
                DB::table('tenant_settings')->insert([
                    'tenant_id' => $invoice->tenant_id,
                    'setting_key' => $key,
                    'setting_value' => (string) $val,
                    'setting_type' => 'integer',
                    'is_encrypted' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
