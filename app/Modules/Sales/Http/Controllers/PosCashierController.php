<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Sales\Domain\Models\RestaurantTable;
use App\Modules\Sales\Domain\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosCashierController extends Controller
{
    public function __construct(
        protected CashierShiftService $shiftService,
        protected PosSalesService $posSalesService,
        protected TenantEntitlementService $entitlementService
    ) {}

    /**
     * Buka Shift Kasir
     */
    public function openShift(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => 'sometimes|integer',
            'cash_register_id' => 'required|integer',
            'pos_terminal_id' => 'sometimes|nullable|integer',
            'opening_cash' => 'required|numeric|min:0',
            'notes' => 'sometimes|nullable|string',
        ]);

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveBranchId($request, $tenantId, isset($validated['branch_id']) ? (int) $validated['branch_id'] : null);

        $requestedRegisterId = (int) $validated['cash_register_id'];
        $register = \Illuminate\Support\Facades\DB::table('cash_registers')
            ->where('tenant_id', $tenantId)
            ->where('id', $requestedRegisterId)
            ->first();
        if (!$register) {
            $register = \Illuminate\Support\Facades\DB::table('cash_registers')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->orderBy('id')
                ->first()
                ?? \Illuminate\Support\Facades\DB::table('cash_registers')
                    ->where('tenant_id', $tenantId)
                    ->orderBy('id')
                    ->first();
        }
        $cashRegisterId = $register ? (int) $register->id : $requestedRegisterId;

        try {
            $shift = $this->shiftService->openShift(
                tenantId: $tenantId,
                branchId: $branchId,
                cashRegisterId: $cashRegisterId,
                userId: $user->id,
                terminalId: !empty($validated['pos_terminal_id']) ? (int) $validated['pos_terminal_id'] : null,
                openingCash: (float) $validated['opening_cash'],
                notes: $validated['notes'] ?? null
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error(
                title: 'Gagal Membuka Shift Kasir',
                message: $e->getMessage(),
                statusCode: 422,
                errorCode: 'ERR_SHIFT_OPEN_CONFLICT'
            );
        }

        return ApiResponse::success($shift, 'Shift kasir berhasil dibuka.', 201);
    }

    /**
     * Catat Kas Masuk / Keluar (Cash Movement)
     */
    public function cashMovement(Request $request): JsonResponse
    {
        $user = $request->user();

        // Normalisasi format payload (type vs movement_type)
        $type = $request->input('type') ?? $request->input('movement_type');
        $shiftIdInput = $request->input('cashier_shift_id') ?? $request->input('shift_id');
        $request->merge([
            'type' => $type,
            'cashier_shift_id' => $shiftIdInput,
        ]);

        $validated = $request->validate([
            'cashier_shift_id' => 'sometimes|integer',
            'shift_id' => 'sometimes|integer',
            'type' => 'required|in:cash_in,cash_out',
            'amount' => 'required|numeric|gt:0',
            'reason' => 'required|string|max:255',
            'notes' => 'sometimes|nullable|string',
        ]);

        $shiftId = (int) ($validated['cashier_shift_id'] ?? $validated['shift_id'] ?? 0);
        $tenantId = $this->resolveTenantId($request);

        try {
            $movement = $this->shiftService->recordCashMovement(
                tenantId: $tenantId,
                shiftId: $shiftId,
                userId: $user->id,
                type: $validated['type'],
                amount: (float) $validated['amount'],
                reason: $validated['reason'],
                notes: $validated['notes'] ?? null
            );
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return ApiResponse::error('Akses Shift Ditolak', $e->getMessage(), 403, 'ERR_FORBIDDEN_SHIFT_ACCESS');
        } catch (\InvalidArgumentException $e) {
            return ApiResponse::error('Catatan Selisih Kas Wajib', $e->getMessage(), 422, 'ERR_VARIANCE_NOTE_REQUIRED');
        }

        return ApiResponse::success($movement, 'Mutasi kas berhasil dicatat.', 201);
    }

    /**
     * Tutup Shift Kasir (Closing & Reconciliation)
     */
    public function closeShift(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'cashier_shift_id' => 'sometimes|integer',
            'shift_id' => 'sometimes|integer',
            'actual_cash' => 'required|numeric|min:0',
            'closing_notes' => 'sometimes|nullable|string',
            'notes' => 'sometimes|nullable|string',
        ]);

        $shiftId = (int) ($validated['cashier_shift_id'] ?? $validated['shift_id'] ?? 0);
        $notes = $validated['closing_notes'] ?? $validated['notes'] ?? null;
        $tenantId = $this->resolveTenantId($request);

        try {
            $shift = $this->shiftService->closeShift(
                tenantId: $tenantId,
                shiftId: $shiftId,
                actualCash: (float) $validated['actual_cash'],
                notes: $notes,
                actorUserId: (int) $user->id
            );
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return ApiResponse::error('Akses Shift Ditolak', $e->getMessage(), 403, 'ERR_FORBIDDEN_SHIFT_ACCESS');
        } catch (\InvalidArgumentException $e) {
            return ApiResponse::error('Catatan Selisih Kas Wajib', $e->getMessage(), 422, 'ERR_VARIANCE_NOTE_REQUIRED');
        }

        return ApiResponse::success($shift, 'Shift kasir berhasil ditutup.');
    }

    /**
     * Shift Aktif Pengguna Saat Ini
     */
    public function currentShift(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveBranchId($request, $tenantId, $request->query('branch_id') ? (int) $request->query('branch_id') : null);

        $shift = $this->shiftService->getCurrentShift(
            tenantId: $tenantId,
            branchId: $branchId,
            userId: $user->id
        );

        if ($shift) {
            $shiftSettingsRow = DB::table('tenant_settings')
                ->where('tenant_id', $tenantId)
                ->where('setting_key', 'store_shift_settings')
                ->value('setting_value');
            if ($shiftSettingsRow) {
                $shiftCfg = json_decode((string) $shiftSettingsRow, true);
                if (is_array($shiftCfg) && !empty($shiftCfg['blind_close'])) {
                    $shift->setAttribute('expected_cash', null);
                    $shift->setAttribute('blind_close', true);
                }
            }
        }

        return ApiResponse::success($shift, 'Status shift kasir saat ini.');
    }

    /**
     * Daftar Metode Pembayaran Aktif Tenant
     */
    public function paymentMethods(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $requestedBranchId = $request->query('branch_id')
            ? (int) $request->query('branch_id')
            : ($request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);

        if ($requestedBranchId !== null && $requestedBranchId > 0) {
            $this->resolveBranchId($request, $tenantId, $requestedBranchId);
        }

        $methods = DB::table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'type', 'is_cash']);

        return ApiResponse::success($methods, 'Daftar metode pembayaran aktif.');
    }

    /**
     * Daftar Gudang Aktif Cabang untuk Kasir (Shared Warehouse + Hak Akses Pengguna)
     * GET /api/v2/pos/warehouses
     */
    public function warehouses(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $requestedBranchId = $request->query('branch_id')
            ? (int) $request->query('branch_id')
            : null;
        $branchId = $this->resolveBranchId($request, $tenantId, $requestedBranchId);

        $allowedWarehouseIds = $user ? $user->accessibleWarehouseIds($tenantId, $branchId) : null;
        if ($allowedWarehouseIds !== null && empty($allowedWarehouseIds)) {
            return ApiResponse::success([], 'Tidak ada gudang aktif yang dapat diakses pada cabang ini.');
        }

        $query = DB::table('branch_warehouse as bw')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.branch_id', $branchId)
            ->where('bw.status', 'active')
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->orderByDesc('bw.is_default')
            ->orderBy('w.id');

        if ($allowedWarehouseIds !== null) {
            $query->whereIn('w.id', $allowedWarehouseIds);
        }

        $warehouses = $query->get([
            'w.id',
            'w.warehouse_code',
            'w.name',
            'w.warehouse_type',
            'bw.is_default',
        ])->map(function ($w) {
            $w->id = (int) $w->id;
            $w->is_default = (bool) $w->is_default;
            return $w;
        })->values();

        return ApiResponse::success($warehouses, 'Daftar gudang aktif cabang untuk kasir.');
    }

    /**
     * Transaksi Kasir POS (Checkout & Pemotongan Stok Persediaan)
     */
    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => 'sometimes|integer',
            'warehouse_id' => 'sometimes|integer',
            'cashier_shift_id' => 'sometimes|nullable|integer',
            'pos_terminal_id' => 'sometimes|nullable|integer',
            'customer_id' => 'sometimes|nullable|integer',
            'recipient_id' => 'sometimes|nullable|integer',
            'recipient_name' => 'sometimes|nullable|string|max:150',
            'recipient_phone' => 'sometimes|nullable|string|max:30',
            'recipient_notes' => 'sometimes|nullable|string|max:255',
            'redeem_points' => 'sometimes|nullable|numeric|min:0',
            'redeem_store_credit' => 'sometimes|nullable|numeric|min:0',
            'order_type' => 'sometimes|string',
            'offline_sale_id' => 'sometimes|nullable|string|max:100',
            'offline_sale_uuid' => 'sometimes|nullable|string|max:100',
            'disable_rounding' => 'sometimes|boolean',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'required|integer',
            'items.*.unit_id' => 'sometimes|nullable|integer',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'sometimes|nullable|numeric|min:0',
            'items.*.discount_percent' => 'sometimes|numeric|min:0',
            'items.*.discount_amount' => 'sometimes|numeric|min:0',
            'items.*.notes' => 'sometimes|nullable|string|max:255',
            'transaction_discount_percent' => 'sometimes|numeric|min:0',
            'transaction_discount_amount' => 'sometimes|numeric|min:0',
            'approval_request_number' => 'sometimes|nullable|string|max:100',
            'additional_charges' => 'sometimes|array',
            'additional_charges.*.charge_type_id' => 'sometimes|nullable|integer',
            'additional_charges.*.name' => 'sometimes|nullable|string|max:100',
            'additional_charges.*.amount' => 'required|numeric|min:0',
            'additional_charges.*.is_taxable' => 'sometimes|boolean',
            'payments' => 'required|array|min:1',
            'payments.*.payment_method_id' => 'required|integer',
            'payments.*.tender_amount' => 'required|numeric|gt:0',
            'payments.*.reference_number' => 'sometimes|nullable|string',
            'payments.*.is_tempo' => 'sometimes|boolean',
            'notes' => 'sometimes|nullable|string',
            'table_id' => 'sometimes|nullable|integer',
            'table_number' => 'sometimes|nullable|string',
        ]);

        $tenantId = $this->resolveTenantId($request);
        if ($txQuotaErr = $this->entitlementService->checkQuota($tenantId, 'transactions')) {
            return ApiResponse::error(
                title: $txQuotaErr['title'] ?? 'Kuota Transaksi Tercapai',
                message: $txQuotaErr['message'] ?? 'Batas transaksi bulanan pada paket langganan Anda telah tercapai.',
                statusCode: 403,
                errorCode: $txQuotaErr['code'] ?? 'ERR_QUOTA_TRANSACTION_EXCEEDED'
            );
        }
        $rawOfflineUuid = $validated['offline_sale_uuid'] ?? $validated['offline_sale_id'] ?? null;
        $offlineSaleUuid = null;
        if (is_string($rawOfflineUuid) && trim($rawOfflineUuid) !== '') {
            $trimmedUuid = strtolower(trim($rawOfflineUuid));
            if (Str::isUuid($trimmedUuid)) {
                $offlineSaleUuid = $trimmedUuid;
            } else {
                $hash = md5($tenantId . ':' . $trimmedUuid);
                $offlineSaleUuid = sprintf(
                    '%s-%s-4%s-8%s-%s',
                    substr($hash, 0, 8),
                    substr($hash, 8, 4),
                    substr($hash, 13, 3),
                    substr($hash, 17, 3),
                    substr($hash, 20, 12)
                );
            }
        }

        $branchId = $this->resolveBranchId($request, $tenantId, isset($validated['branch_id']) ? (int) $validated['branch_id'] : null);
        $requestedWarehouseId = (int) ($validated['warehouse_id'] ?? 0);

        // Tahap 4: Resolusi gudang via branch_warehouse dan hak akses user (tanpa fallback ke warehouses.branch_id)
        if ($requestedWarehouseId > 0) {
            $warehouse = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
                ->join('branches as b', 'b.id', '=', 'bw.branch_id')
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.warehouse_id', $requestedWarehouseId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->where('b.tenant_id', $tenantId)
                ->where('b.status', 'active')
                ->select('w.*')
                ->first();

            if (!$warehouse) {
                return ApiResponse::error(
                    title: 'Gudang Cabang Tidak Tersedia',
                    message: 'Gudang tidak valid, tidak aktif, atau tidak terhubung dengan cabang ini.',
                    statusCode: 422,
                    errorCode: 'ERR_WAREHOUSE_NOT_FOUND'
                );
            }

            if ($user && !$user->canAccessWarehouse($requestedWarehouseId, $branchId, $tenantId)) {
                return ApiResponse::error(
                    title: 'Akses Gudang Ditolak',
                    message: 'Anda tidak memiliki hak akses untuk menggunakan gudang ini.',
                    statusCode: 403,
                    errorCode: 'ERR_FORBIDDEN_WAREHOUSE_ACCESS'
                );
            }
        } else {
            $defaultQuery = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
                ->join('branches as b', 'b.id', '=', 'bw.branch_id')
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->where('b.tenant_id', $tenantId)
                ->where('b.status', 'active');

            if ($user) {
                $allowedWarehouseIds = $user->accessibleWarehouseIds($tenantId, $branchId);
                if ($allowedWarehouseIds !== null) {
                    if (empty($allowedWarehouseIds)) {
                        return ApiResponse::error(
                            title: 'Gudang Cabang Tidak Tersedia',
                            message: 'Tidak ada gudang aktif yang dapat Anda akses pada cabang ini.',
                            statusCode: 422,
                            errorCode: 'ERR_WAREHOUSE_NOT_FOUND'
                        );
                    }
                    $defaultQuery->whereIn('w.id', $allowedWarehouseIds);
                }
            }

            $warehouse = $defaultQuery
                ->orderByDesc('bw.is_default')
                ->orderBy('w.id')
                ->select('w.*')
                ->first();

            if (!$warehouse) {
                return ApiResponse::error(
                    title: 'Gudang Cabang Tidak Tersedia',
                    message: 'Gudang default aktif tidak ditemukan untuk cabang ini.',
                    statusCode: 422,
                    errorCode: 'ERR_WAREHOUSE_NOT_FOUND'
                );
            }
        }

        $warehouseId = (int) $warehouse->id;

        $payload = array_merge($validated, [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'user_id' => $user->id,
            'offline_sale_uuid' => $offlineSaleUuid,
            'is_online_checkout' => true,
        ]);

        try {
            $sale = $this->posSalesService->checkout($payload);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return ApiResponse::error(
                title: 'Transaksi Kasir Ditolak',
                message: $e->getMessage(),
                statusCode: 422,
                errorCode: 'ERR_POS_CHECKOUT_REJECTED'
            );
        }

        // Bebaskan status meja jika transaksi kasir terkait meja restoran
        if (!empty($validated['table_id'])) {
            RestaurantTable::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['table_id'])
                ->update([
                    'status' => 'available',
                    'customer_name' => null,
                    'current_cart' => null,
                    'active_sale_id' => $sale->id,
                ]);
        } elseif (!empty($validated['table_number'])) {
            RestaurantTable::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('table_number', $validated['table_number'])
                ->update([
                    'status' => 'available',
                    'customer_name' => null,
                    'current_cart' => null,
                    'active_sale_id' => $sale->id,
                ]);
        }

        return ApiResponse::success($sale, 'Transaksi penjualan berhasil diproses.', 201);
    }

    /**
     * Riwayat Transaksi Kasir
     */
    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => 'sometimes|nullable|string|max:20',
            'cashier_id' => 'sometimes|nullable|integer',
            'date' => 'sometimes|nullable|date_format:Y-m-d',
            'start_date' => 'sometimes|nullable|date_format:Y-m-d',
            'end_date' => array_values(array_filter([
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                $request->filled('start_date') ? 'after_or_equal:start_date' : null,
            ])),
            'search' => 'sometimes|nullable|string|max:150',
        ]);

        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $rawBranchParam = $validated['branch_id'] ?? null;
        $allowedBranchIds = $user ? $user->accessibleBranchIds($tenantId) : null;

        $isSupervisorOrAbove = $user && (
            in_array(strtolower((string) $user->role), ['super_admin', 'platform_support', 'platform_finance'], true)
            || \App\Core\Authorization\PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin', 'supervisor', 'manager'], $tenantId)
        );

        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $rawTimezone = DB::table('tenants')->where('id', $tenantId)->value('timezone');
        $tenantTz = $appTz;
        if (is_string($rawTimezone) && trim($rawTimezone) !== '') {
            try {
                new \DateTimeZone($rawTimezone);
                $tenantTz = $rawTimezone;
            } catch (\Throwable) {
                $tenantTz = $appTz;
            }
        }

        $query = Sale::where('tenant_id', $tenantId);

        if ($rawBranchParam === 'all') {
            if ($allowedBranchIds !== null) {
                if (empty($allowedBranchIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('branch_id', $allowedBranchIds);
                }
            }
        } else {
            $requestedBranchId = ($rawBranchParam !== null && ctype_digit((string) $rawBranchParam) && (int) $rawBranchParam > 0)
                ? (int) $rawBranchParam
                : null;
            $branchId = $this->resolveBranchId($request, $tenantId, $requestedBranchId);
            $query->where('branch_id', $branchId);
        }

        // Kasir hanya melihat transaksinya sendiri; Supervisor/Admin/Owner dapat melihat & memfilter kasir
        if ($user && !$isSupervisorOrAbove) {
            $query->where('user_id', $user->id);
        } elseif (!empty($validated['cashier_id'])) {
            $query->where('user_id', (int) $validated['cashier_id']);
        }

        $query->with([
            'items',
            'customer',
            'recipient',
            'user:id,name',
            'receivable',
            'paymentAllocations.payment.paymentMethod',
        ])
        ->orderBy('id', 'desc');

        if (!empty($validated['start_date']) || !empty($validated['end_date'])) {
            $startBound = !empty($validated['start_date'])
                ? Carbon::createFromFormat('!Y-m-d', $validated['start_date'], $tenantTz)
                    ->startOfDay()
                    ->setTimezone($appTz)
                    ->format('Y-m-d H:i:s')
                : null;
            $exclusiveEndBound = !empty($validated['end_date'])
                ? Carbon::createFromFormat('!Y-m-d', $validated['end_date'], $tenantTz)
                    ->addDay()
                    ->startOfDay()
                    ->setTimezone($appTz)
                    ->format('Y-m-d H:i:s')
                : null;

            $query->where(function ($dateQuery) use ($startBound, $exclusiveEndBound) {
                $dateQuery->where(function ($q) use ($startBound, $exclusiveEndBound) {
                    $q->whereNotNull('sale_date');
                    if ($startBound !== null) {
                        $q->where('sale_date', '>=', $startBound);
                    }
                    if ($exclusiveEndBound !== null) {
                        $q->where('sale_date', '<', $exclusiveEndBound);
                    }
                })->orWhere(function ($q) use ($startBound, $exclusiveEndBound) {
                    $q->whereNull('sale_date');
                    if ($startBound !== null) {
                        $q->where('created_at', '>=', $startBound);
                    }
                    if ($exclusiveEndBound !== null) {
                        $q->where('created_at', '<', $exclusiveEndBound);
                    }
                });
            });
        } elseif (!empty($validated['date'])) {
            $dateStartBound = Carbon::createFromFormat('!Y-m-d', $validated['date'], $tenantTz)
                ->startOfDay()
                ->setTimezone($appTz)
                ->format('Y-m-d H:i:s');
            $dateExclusiveEndBound = Carbon::createFromFormat('!Y-m-d', $validated['date'], $tenantTz)
                ->addDay()
                ->startOfDay()
                ->setTimezone($appTz)
                ->format('Y-m-d H:i:s');

            $query->where('created_at', '>=', $dateStartBound)
                ->where('created_at', '<', $dateExclusiveEndBound);
        }

        if (!empty($validated['search'])) {
            $search = trim((string) $validated['search']);
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('recipient_name', 'like', "%{$search}%")
                  ->orWhere('grand_total', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('recipient', function ($rq) use ($search) {
                      $rq->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('notes', 'like', "%{$search}%");
                  })
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('items', function ($iq) use ($search) {
                      $iq->where('product_name', 'like', "%{$search}%");
                  });
            });
        }

        $branchNames = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->pluck('name', 'id');

        $limit = (!empty($validated['search']) || !empty($validated['start_date']) || !empty($validated['end_date'])) ? 100 : 50;
        $sales = $query->limit($limit)->get()->map(function ($sale) use ($branchNames) {
            $methods = $sale->paymentAllocations
                ->map(fn ($alloc) => $alloc->payment?->paymentMethod?->name)
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($sale->receivable) {
                $methods[] = 'Tempo / Piutang';
            }

            $sale->setAttribute(
                'payment_method_label',
                count($methods) > 0 ? implode(' + ', $methods) : 'Tunai'
            );
            $sale->setAttribute('cashier_name', $sale->user?->name ?? 'Kasir Utama');
            $sale->setAttribute('branch_name', $branchNames[$sale->branch_id] ?? null);
            return $sale;
        });

        return ApiResponse::success($sales, 'Daftar riwayat transaksi penjualan.');
    }

    private function resolveTenantId(Request $request): int
    {
        $context = app(\App\Core\Tenancy\TenantContext::class);
        if ($context->hasTenant()) {
            return $context->id();
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        return $tenantId;
    }

    private function resolveBranchId(Request $request, int $tenantId, ?int $requestedBranchId = null): int
    {
        $user = $request->user();
        $branchId = $requestedBranchId && $requestedBranchId > 0
            ? $requestedBranchId
            : (int) ($user?->resolveActiveBranchId() ?? 0);

        if ($branchId <= 0) {
            abort(400, 'Cabang tidak teridentifikasi.');
        }

        $belongsToTenant = \Illuminate\Support\Facades\DB::table('branches')
            ->where('id', $branchId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (!$belongsToTenant) {
            abort(403, 'Cabang bukan milik tenant aktif.');
        }

        if ($user && !$user->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke cabang ini.');
        }

        return $branchId;
    }

    /**
     * Pembatalan Penuh Transaksi Penjualan Selesai (Void Sale) — BF-RET-001
     * POST /api/v2/pos/sales/{id}/void
     */
    public function voidSale(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);

        try {
            $sale = $this->posSalesService->voidSale(
                tenantId: $tenantId,
                saleId: $id,
                userId: (int) $user->id,
                reason: (string) $validated['reason']
            );
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return ApiResponse::error('Akses Ditolak', $e->getMessage(), 403, 'ERR_FORBIDDEN_VOID_SALE');
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Gagal Membatalkan Transaksi', $e->getMessage(), 422, 'ERR_VOID_SALE_FAILED');
        }

        return ApiResponse::success($sale, 'Transaksi penjualan berhasil dibatalkan (void).');
    }

    /**
     * Daftar Laci/Register Kasir Aktif pada Cabang (BF-SHIFT-001)
     * GET /api/v2/pos/registers
     */
    public function registers(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveBranchId($request, $tenantId, $request->query('branch_id') ? (int) $request->query('branch_id') : null);

        $registers = DB::table('cash_registers')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->orderBy('id')
            ->get();

        return ApiResponse::success($registers, 'Daftar laci kasir cabang berhasil diambil.');
    }
}
