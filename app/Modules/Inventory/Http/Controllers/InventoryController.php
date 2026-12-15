<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Application\Services\MovingAverageCostService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryTransaction;
use App\Modules\Inventory\Domain\Models\StockCount;
use App\Modules\Inventory\Domain\Models\StockTransfer;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class InventoryController
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected StockOpnameService $opnameService,
        protected MovingAverageCostService $macService
    ) {}

    /**
     * Dapatkan daftar saldo stok gudang
     * GET /api/v2/inventory/balances
     */
    public function balances(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $warehouseId = $request->query('warehouse_id');
        $variantId = $request->query('product_variant_id');

        $query = InventoryBalance::withoutGlobalScopes()
            ->with(['variant.product', 'variant.baseUnit', 'warehouse'])
            ->where('tenant_id', $tenantId);

        $this->applyWarehouseReadScope($request, $query, $tenantId, $warehouseId);

        if ($variantId) {
            $query->where('product_variant_id', (int) $variantId);
        }

        $balances = $query->paginate(20);

        return ApiResponse::success($balances, 'Daftar saldo stok persediaan berhasil diambil.');
    }

    /**
     * Penyesuaian stok manual / opname / tambah stok langsung
     * POST /api/v2/inventory/adjust
     */
    public function adjust(Request $request): JsonResponse
    {
        $adjType = $request->input('adjustment_type');
        $direction = $request->input('direction');
        if (!$direction && $adjType) {
            $direction = in_array($adjType, ['decrease', 'out'], true) ? 'out' : 'in';
        }

        $quantity = $request->input('quantity') ?? $request->input('adjusted_qty');
        $notes = $request->input('notes') ?? $request->input('reason');

        $request->merge([
            'direction' => $direction ?: 'in',
            'quantity' => $quantity,
            'notes' => $notes,
        ]);

        $minQty = $adjType === 'set' ? 0 : 0.0001;
        $validated = $request->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'product_variant_id' => ['required', 'integer'],
            'direction' => ['required', 'in:in,out'],
            'quantity' => ['required', 'numeric', "min:{$minQty}"],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
            'transaction_type' => ['nullable', 'in:adjustment,direct_restock'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $variantId = (int) $validated['product_variant_id'];
        $user = $request->user();

        $warehouse = $this->resolveAuthorizedWarehouse(
            request: $request,
            tenantId: $tenantId,
            warehouseId: !empty($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
            branchIdInput: !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );
        $warehouseId = (int) $warehouse->id;
        $this->assertTenantVariant($tenantId, $variantId);

        $effectiveDirection = $validated['direction'];
        $effectiveQty = (float) $validated['quantity'];

        $result = DB::transaction(function () use (
            $request,
            $validated,
            $adjType,
            $tenantId,
            $warehouseId,
            $variantId,
            $user,
            $effectiveDirection,
            $effectiveQty
        ) {
            if ($adjType === 'set') {
                // Kunci baris saldo untuk mencegah race condition TOCTOU & baca on_hand_qty (bukan available_qty) — BF-INV-002
                $balanceRow = DB::table('inventory_balances')
                    ->where('tenant_id', $tenantId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $variantId)
                    ->lockForUpdate()
                    ->first();

                $currentQty = (float) ($balanceRow->on_hand_qty ?? 0);
                $diff = round($effectiveQty - $currentQty, 6);
                if (abs($diff) < 0.0001) {
                    return [
                        'unchanged' => true,
                        'on_hand_qty' => $currentQty,
                        'available_qty' => (float) ($balanceRow->available_qty ?? 0),
                    ];
                }

                $effectiveDirection = $diff > 0 ? 'in' : 'out';
                $effectiveQty = abs($diff);
            }

            if ($effectiveDirection === 'in') {
                $rawCost = $request->input('unit_cost');
                $unitCost = ($rawCost !== null && $rawCost !== '' && (float) $rawCost > 0)
                    ? (float) $rawCost
                    : null;

                $txType = $validated['transaction_type'] ?? 'adjustment';
                $defaultNotes = $adjType === 'set'
                    ? 'Set Nilai Absolut Stok'
                    : ($txType === 'direct_restock' ? 'Tambah Stok Langsung' : 'Manual Stock Adjustment In');

                $txResult = $this->inventoryService->recordStockIn(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    productVariantId: $variantId,
                    quantity: $effectiveQty,
                    unitCost: $unitCost,
                    transactionType: $txType,
                    notes: $validated['notes'] ?? $defaultNotes,
                    userId: $user?->id
                );

                $resolvedUnitCost = (float) ($txResult['new_cost'] ?? $txResult['unit_cost'] ?? $unitCost ?? 0.0);
                $costDelta = round($effectiveQty * $resolvedUnitCost, 4);
            } else {
                $txResult = $this->inventoryService->recordStockOut(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    productVariantId: $variantId,
                    quantity: $effectiveQty,
                    transactionType: 'adjustment',
                    notes: $validated['notes'] ?? ($adjType === 'set' ? 'Set Nilai Absolut Stok' : 'Manual Stock Adjustment Out'),
                    userId: $user?->id
                );

                $resolvedUnitCost = (float) ($txResult['unit_cost'] ?? 0.0);
                $costDelta = -round($effectiveQty * $resolvedUnitCost, 4);
            }

            return $txResult;
        });

        if (!empty($result['unchanged'])) {
            return ApiResponse::success($result, 'Stok sistem sudah sesuai dengan nilai absolut yang dimasukkan (selisih 0).');
        }

        return ApiResponse::success($result, 'Penyesuaian stok berhasil disimpan.', Response::HTTP_CREATED);
    }

    /**
     * Riwayat mutasi inventori
     * GET /api/v2/inventory/transactions
     */
    public function transactions(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $warehouseId = $request->query('warehouse_id');

        $query = InventoryTransaction::withoutGlobalScopes()
            ->with(['items.variant.product'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        $this->applyWarehouseReadScope($request, $query, $tenantId, $warehouseId);

        $transactions = $query->paginate(20);

        return ApiResponse::success($transactions, 'Riwayat mutasi buku besar stok.');
    }

    /**
     * Daftar Gudang
     * GET /api/v2/inventory/warehouses
     */
    public function warehouses(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if ($branchId !== null && $user instanceof User && !$user->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses pada cabang ini.');
        }

        $allowedWarehouseIds = $user instanceof User ? $user->accessibleWarehouseIds($tenantId, $branchId) : null;

        if ($allowedWarehouseIds !== null && empty($allowedWarehouseIds)) {
            return ApiResponse::success([], 'Daftar gudang persediaan berhasil diambil.');
        }

        $query = DB::table('warehouses as w')
            ->leftJoin('branches as b', 'b.id', '=', 'w.branch_id')
            ->where('w.tenant_id', $tenantId)
            ->orderByDesc('w.is_default')
            ->orderBy('w.id');

        if ($branchId !== null) {
            $query->whereExists(function ($sub) use ($tenantId, $branchId) {
                $sub->select(DB::raw(1))
                    ->from('branch_warehouse as bw')
                    ->whereColumn('bw.warehouse_id', 'w.id')
                    ->where('bw.tenant_id', $tenantId)
                    ->where('bw.branch_id', $branchId)
                    ->where('bw.status', 'active');
            });
        }

        if ($allowedWarehouseIds !== null) {
            $query->whereIn('w.id', $allowedWarehouseIds);
        }

        $warehouses = $query->get([
            'w.*',
            'b.name as branch_name',
        ])->values();

        $totalWarehouses = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->count();

        $warehouses = $warehouses->map(function ($wh) use ($tenantId, $totalWarehouses) {
            $relations = $this->findWarehouseRelations($tenantId, (int) $wh->id);
            $wh->relations = $relations;
            $wh->has_relations = !empty($relations);
            $wh->can_delete = !(bool) $wh->is_default && empty($relations) && $totalWarehouses > 1;
            return $wh;
        });

        return ApiResponse::success($warehouses, 'Daftar gudang persediaan berhasil diambil.');
    }

    /**
     * Hapus Gudang (hanya jika tidak berstatus default dan tidak memiliki relasi dengan tabel mana pun)
     * DELETE /api/v2/inventory/warehouses/{id}
     */
    public function deleteWarehouse(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $warehouse = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$warehouse) {
            return ApiResponse::error(
                title: 'Gudang Tidak Ditemukan',
                message: 'Gudang tidak ditemukan pada toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_WAREHOUSE_NOT_FOUND'
            );
        }

        $this->validateBranchAccessForWarehouseMutation(
            $request,
            $tenantId,
            $warehouse->branch_id !== null ? (int) $warehouse->branch_id : null
        );

        if ((bool) $warehouse->is_default) {
            return ApiResponse::error(
                title: 'Gudang Default Tidak Dapat Dihapus',
                message: 'Gudang default toko tidak dapat dihapus. Pindahkan status default ke gudang lain terlebih dahulu.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DEFAULT_WAREHOUSE_PROTECTED'
            );
        }

        if (!app(TenantEntitlementService::class)->hasFeature($tenantId, 'inventory.multi_warehouse')) {
            return ApiResponse::error(
                title: 'Fitur Multi-Gudang Tidak Tersedia',
                message: 'Pengelolaan gudang tambahan memerlukan fitur Multi-Warehouse yang aktif.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['inventory.multi_warehouse']]
            );
        }

        $otherWarehouses = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', '!=', $id)
            ->exists();
        if (!$otherWarehouses) {
            return ApiResponse::error(
                title: 'Tidak Dapat Menghapus Gudang Terakhir',
                message: 'Toko harus memiliki minimal satu gudang.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_LAST_WAREHOUSE'
            );
        }

        $relations = $this->findWarehouseRelations($tenantId, $id);
        if (!empty($relations)) {
            return ApiResponse::error(
                title: 'Gudang Masih Memiliki Relasi',
                message: 'Gudang ini tidak dapat dihapus karena masih terhubung dengan: ' . implode(', ', $relations) . '. Nonaktifkan status gudang melalui Edit jika tidak digunakan lagi.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_WAREHOUSE_HAS_RELATIONS'
            );
        }

        DB::transaction(function () use ($warehouse, $tenantId) {
            $locked = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $warehouse->id)
                ->lockForUpdate()
                ->first();

            if ($locked) {
                $locked->delete();
            }
        });

        \App\Modules\SaaS\Application\Services\TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'inventory',
            'WAREHOUSE_DELETED',
            "Gudang \"{$warehouse->name}\" ({$warehouse->warehouse_code}) dihapus karena tidak memiliki relasi.",
            'important',
            'Warehouse',
            $id
        );

        return ApiResponse::success(['deleted' => true, 'id' => $id], 'Gudang berhasil dihapus.');
    }

    /**
     * Periksa seluruh tabel yang memiliki relasi ke gudang tertentu.
     *
     * @return array<int, string>
     */
    private function findWarehouseRelations(int $tenantId, int $warehouseId): array
    {
        $checks = [
            ['table' => 'branch_warehouse', 'col' => 'warehouse_id', 'label' => 'Pemetaan Cabang'],
            ['table' => 'user_warehouse_access', 'col' => 'warehouse_id', 'label' => 'Hak Akses Pengguna'],
            ['table' => 'inventory_balances', 'col' => 'warehouse_id', 'label' => 'Saldo Stok'],
            ['table' => 'inventory_cost_balances', 'col' => 'warehouse_id', 'label' => 'Saldo Nilai/MAC'],
            ['table' => 'inventory_transactions', 'col' => 'warehouse_id', 'label' => 'Mutasi Stok'],
            ['table' => 'goods_receipts', 'col' => 'warehouse_id', 'label' => 'Penerimaan Barang / Pembelian'],
            ['table' => 'purchase_returns', 'col' => 'warehouse_id', 'label' => 'Retur Pembelian'],
            ['table' => 'stock_transfers', 'col' => 'source_warehouse_id', 'label' => 'Transfer Stok (Asal)'],
            ['table' => 'stock_transfers', 'col' => 'destination_warehouse_id', 'label' => 'Transfer Stok (Tujuan)'],
            ['table' => 'stock_counts', 'col' => 'warehouse_id', 'label' => 'Stock Opname'],
            ['table' => 'sales', 'col' => 'warehouse_id', 'label' => 'Transaksi Penjualan'],
            ['table' => 'order_fulfillments', 'col' => 'warehouse_id', 'label' => 'Fulfillment Order'],
            ['table' => 'inventory_reservations', 'col' => 'warehouse_id', 'label' => 'Reservasi Stok'],
            ['table' => 'inventory_lot_balances', 'col' => 'warehouse_id', 'label' => 'Stok Batch/Lot'],
            ['table' => 'inventory_serials', 'col' => 'warehouse_id', 'label' => 'Nomor Seri'],
            ['table' => 'warehouse_locations', 'col' => 'warehouse_id', 'label' => 'Lokasi Rak Gudang'],
            ['table' => 'inventory_warehouse_settings', 'col' => 'warehouse_id', 'label' => 'Pengaturan Gudang'],
            ['table' => 'analytics_inventory_snapshots', 'col' => 'warehouse_id', 'label' => 'Snapshot Analitik'],
        ];

        $found = [];
        foreach ($checks as $check) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($check['table'])) {
                continue;
            }
            $exists = DB::table($check['table'])
                ->where('tenant_id', $tenantId)
                ->where($check['col'], $warehouseId)
                ->exists();
            if ($exists && !in_array($check['label'], $found, true)) {
                $found[] = $check['label'];
            }
        }

        return $found;
    }

    /**
     * Tambah Gudang Baru
     * POST /api/v2/inventory/warehouses
     */
    public function createWarehouse(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $existingWarehouseCount = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->count();
        if ($existingWarehouseCount >= 1 && !$entitlementService->hasFeature($tenantId, 'inventory.multi_warehouse')) {
            return ApiResponse::error(
                title: 'Fitur Multi-Gudang Tidak Tersedia',
                message: 'Penambahan gudang tambahan memerlukan fitur Multi-Warehouse pada paket atau Add-On Anda.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['inventory.multi_warehouse']]
            );
        }

        if ($quotaErr = $entitlementService->checkQuota($tenantId, 'warehouses')) {
            return ApiResponse::error(
                title: $quotaErr['title'],
                message: $quotaErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $quotaErr['code']
            );
        }

        $validated = $request->validate([
            'warehouse_code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warehouse_type' => ['nullable', 'in:storage,sales,transit,damaged,other'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_default' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $targetBranchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $this->validateBranchAccessForWarehouseMutation($request, $tenantId, $targetBranchId);

        $code = strtoupper(trim($validated['warehouse_code']));
        $exists = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_code', $code)
            ->exists();
        if ($exists) {
            return ApiResponse::error(
                title: 'Kode Gudang Sudah Digunakan',
                message: "Kode gudang {$code} sudah terdaftar pada toko Anda.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DUPLICATE_WAREHOUSE_CODE'
            );
        }

        $isDefault = (bool) ($validated['is_default'] ?? false) && (($validated['status'] ?? 'active') === 'active');

        $warehouse = DB::transaction(function () use ($tenantId, $targetBranchId, $code, $validated, $isDefault) {
            if ($isDefault) {
                $this->resetDefaultWarehouseScope($tenantId, $targetBranchId);
            }

            $created = Warehouse::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $targetBranchId,
                'warehouse_code' => $code,
                'name' => trim($validated['name']),
                'warehouse_type' => $validated['warehouse_type'] ?? 'storage',
                'address' => $validated['address'] ?? null,
                'is_default' => $isDefault,
                'status' => $validated['status'] ?? 'active',
            ]);

            if ($targetBranchId !== null && $targetBranchId > 0) {
                if ($isDefault) {
                    DB::table('branch_warehouse')
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $targetBranchId)
                        ->lockForUpdate()
                        ->update(['is_default' => false]);
                }

                DB::table('branch_warehouse')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'branch_id' => $targetBranchId,
                    'warehouse_id' => (int) $created->id,
                    'is_default' => $isDefault,
                    'status' => $created->status === 'inactive' ? 'inactive' : 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $created;
        });

        return ApiResponse::success($warehouse, 'Gudang berhasil ditambahkan.', Response::HTTP_CREATED);
    }

    /**
     * Perbarui Data & Status Gudang
     * PUT /api/v2/inventory/warehouses/{id}
     */
    public function updateWarehouse(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $warehouse = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$warehouse) {
            return ApiResponse::error(
                title: 'Gudang Tidak Ditemukan',
                message: 'Gudang tidak ditemukan pada toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_WAREHOUSE_NOT_FOUND'
            );
        }

        $this->validateBranchAccessForWarehouseMutation(
            $request,
            $tenantId,
            $warehouse->branch_id !== null ? (int) $warehouse->branch_id : null
        );

        if (!(bool) $warehouse->is_default && !app(TenantEntitlementService::class)->hasFeature($tenantId, 'inventory.multi_warehouse')) {
            return ApiResponse::error(
                title: 'Fitur Multi-Gudang Tidak Tersedia',
                message: 'Pengelolaan gudang tambahan memerlukan fitur Multi-Warehouse yang aktif.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['inventory.multi_warehouse']]
            );
        }

        $validated = $request->validate([
            'warehouse_code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warehouse_type' => ['required', 'in:storage,sales,transit,damaged,other'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_default' => ['required', 'boolean'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $targetBranchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $this->validateBranchAccessForWarehouseMutation($request, $tenantId, $targetBranchId);

        $code = strtoupper(trim($validated['warehouse_code']));
        $duplicate = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_code', $code)
            ->where('id', '!=', $id)
            ->exists();
        if ($duplicate) {
            return ApiResponse::error(
                title: 'Kode Gudang Sudah Digunakan',
                message: "Kode gudang {$code} sudah digunakan oleh gudang lain.",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DUPLICATE_WAREHOUSE_CODE'
            );
        }

        if ($validated['status'] === 'inactive') {
            $activeOther = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', '!=', $id)
                ->where('status', 'active')
                ->exists();
            if (!$activeOther) {
                return ApiResponse::error(
                    title: 'Tidak Dapat Menonaktifkan Gudang',
                    message: 'Toko harus memiliki minimal satu gudang aktif.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_LAST_ACTIVE_WAREHOUSE'
                );
            }
        }

        $isDefault = (bool) $validated['is_default'] && $validated['status'] === 'active';

        DB::transaction(function () use ($warehouse, $tenantId, $targetBranchId, $id, $code, $validated, $isDefault) {
            if ($isDefault) {
                $this->resetDefaultWarehouseScope($tenantId, $targetBranchId, $id);
            }

            $warehouse->update([
                'warehouse_code' => $code,
                'name' => trim($validated['name']),
                'branch_id' => $targetBranchId,
                'warehouse_type' => $validated['warehouse_type'],
                'address' => $validated['address'] ?? null,
                'is_default' => $isDefault,
                'status' => $validated['status'],
            ]);

            if ($targetBranchId !== null && $targetBranchId > 0) {
                if ($isDefault) {
                    DB::table('branch_warehouse')
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $targetBranchId)
                        ->where('warehouse_id', '!=', $id)
                        ->lockForUpdate()
                        ->update(['is_default' => false, 'updated_at' => now()]);
                }

                $bwStatus = $validated['status'] === 'inactive' ? 'inactive' : 'active';
                $existingBw = DB::table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $targetBranchId)
                    ->where('warehouse_id', $id)
                    ->first();

                if ($existingBw) {
                    DB::table('branch_warehouse')
                        ->where('id', $existingBw->id)
                        ->update([
                            'is_default' => $isDefault,
                            'status' => $bwStatus,
                            'updated_at' => now(),
                        ]);
                } else {
                    DB::table('branch_warehouse')->insert([
                        'tenant_id' => $tenantId,
                        'branch_id' => $targetBranchId,
                        'warehouse_id' => $id,
                        'is_default' => $isDefault,
                        'status' => $bwStatus,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        return ApiResponse::success($warehouse->fresh(), 'Data gudang berhasil diperbarui.');
    }

    /**
     * Daftar Mapping Cabang–Gudang (M:N) beserta gudang yang belum dipetakan.
     * GET /api/v2/inventory/branch-warehouses
     */
    public function branchWarehouses(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();
        $allowedBranchIds = $user instanceof User ? $user->accessibleBranchIds($tenantId) : null;

        if ($allowedBranchIds !== null && empty($allowedBranchIds)) {
            return ApiResponse::success([
                'mappings' => [],
                'unmapped_warehouses' => [],
            ], 'Daftar relasi cabang dan gudang.');
        }

        $branchIdFilter = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $warehouseIdFilter = $request->query('warehouse_id') ? (int) $request->query('warehouse_id') : null;

        if ($branchIdFilter && $user instanceof User && !$user->canAccessBranch($branchIdFilter, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses pada cabang ini.');
        }

        $query = DB::table('branch_warehouse as bw')
            ->join('branches as b', function ($join) {
                $join->on('b.id', '=', 'bw.branch_id')
                    ->on('b.tenant_id', '=', 'bw.tenant_id');
            })
            ->join('warehouses as w', function ($join) {
                $join->on('w.id', '=', 'bw.warehouse_id')
                    ->on('w.tenant_id', '=', 'bw.tenant_id');
            })
            ->where('bw.tenant_id', $tenantId)
            ->orderBy('bw.branch_id')
            ->orderByDesc('bw.is_default')
            ->orderBy('bw.id');

        if ($allowedBranchIds !== null) {
            $query->whereIn('bw.branch_id', $allowedBranchIds);
        }

        if ($branchIdFilter) {
            $query->where('bw.branch_id', $branchIdFilter);
        }

        if ($warehouseIdFilter) {
            $query->where('bw.warehouse_id', $warehouseIdFilter);
        }

        $mappings = $query->get([
            'bw.id',
            'bw.tenant_id',
            'bw.branch_id',
            'bw.warehouse_id',
            'bw.is_default',
            'bw.status',
            'bw.created_at',
            'bw.updated_at',
            'b.branch_code',
            'b.name as branch_name',
            'b.status as branch_status',
            'w.warehouse_code',
            'w.name as warehouse_name',
            'w.warehouse_type',
            'w.status as warehouse_status',
        ]);

        $unmappedWarehouses = [];
        if ($allowedBranchIds === null) {
            $unmappedWarehouses = DB::table('warehouses as w')
                ->where('w.tenant_id', $tenantId)
                ->whereNotExists(function ($sub) use ($tenantId) {
                    $sub->select(DB::raw(1))
                        ->from('branch_warehouse as bw')
                        ->whereColumn('bw.warehouse_id', 'w.id')
                        ->where('bw.tenant_id', $tenantId);
                })
                ->orderBy('w.id')
                ->get(['w.id', 'w.warehouse_code', 'w.name', 'w.warehouse_type', 'w.status'])
                ->all();
        }

        return ApiResponse::success([
            'mappings' => $mappings,
            'unmapped_warehouses' => $unmappedWarehouses,
        ], 'Daftar relasi cabang dan gudang berhasil diambil.');
    }

    /**
     * Hubungkan Gudang ke Cabang (M:N)
     * POST /api/v2/inventory/branch-warehouses
     */
    public function attachBranchWarehouse(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)],
            'is_default' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $branchId = (int) $validated['branch_id'];
        $warehouseId = (int) $validated['warehouse_id'];

        if ($user instanceof User && !$user->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengatur gudang pada cabang ini.');
        }

        $duplicate = DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('warehouse_id', $warehouseId)
            ->exists();

        if ($duplicate) {
            return ApiResponse::error(
                title: 'Relasi Sudah Ada',
                message: 'Gudang tersebut sudah terhubung dengan cabang yang dipilih.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_DUPLICATE_BRANCH_WAREHOUSE'
            );
        }

        $status = $validated['status'] ?? 'active';
        $isDefault = (bool) ($validated['is_default'] ?? false);

        if ($isDefault) {
            $warehouseActive = DB::table('warehouses')
                ->where('id', $warehouseId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if ($status !== 'active' || !$warehouseActive) {
                return ApiResponse::error(
                    title: 'Gudang Default Harus Aktif',
                    message: 'Hanya gudang aktif dengan relasi aktif yang dapat dijadikan gudang default cabang.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_INACTIVE_DEFAULT_WAREHOUSE'
                );
            }
        }

        $mapping = DB::transaction(function () use ($tenantId, $branchId, $warehouseId, $isDefault, $status) {
            if ($isDefault) {
                DB::table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $branchId)
                    ->lockForUpdate()
                    ->update([
                        'is_default' => false,
                        'updated_at' => now(),
                    ]);
            }

            $id = DB::table('branch_warehouse')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'is_default' => $isDefault,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('branch_warehouse')->where('id', $id)->first();
        });

        return ApiResponse::success($mapping, 'Gudang berhasil dihubungkan ke cabang.', Response::HTTP_CREATED);
    }

    /**
     * Perbarui Status atau Default Gudang pada Cabang
     * PUT /api/v2/inventory/branch-warehouses/{id}
     */
    public function updateBranchWarehouse(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $mapping = DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$mapping) {
            return ApiResponse::error(
                title: 'Relasi Tidak Ditemukan',
                message: 'Relasi cabang dan gudang tidak ditemukan pada toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BRANCH_WAREHOUSE_NOT_FOUND'
            );
        }

        if ($user instanceof User && !$user->canAccessBranch((int) $mapping->branch_id, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah relasi gudang pada cabang ini.');
        }

        $validated = $request->validate([
            'is_default' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $newStatus = $validated['status'] ?? $mapping->status;
        $newIsDefault = array_key_exists('is_default', $validated)
            ? (bool) $validated['is_default']
            : (bool) $mapping->is_default;

        if ($newStatus === 'inactive') {
            $newIsDefault = false;
        }

        if ($newIsDefault) {
            $warehouseActive = DB::table('warehouses')
                ->where('id', (int) $mapping->warehouse_id)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if ($newStatus !== 'active' || !$warehouseActive) {
                return ApiResponse::error(
                    title: 'Gudang Default Harus Aktif',
                    message: 'Hanya gudang aktif dengan relasi aktif yang dapat dijadikan gudang default cabang.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_INACTIVE_DEFAULT_WAREHOUSE'
                );
            }
        }

        $updated = DB::transaction(function () use ($tenantId, $mapping, $id, $newIsDefault, $newStatus) {
            if ($newIsDefault) {
                DB::table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', (int) $mapping->branch_id)
                    ->where('id', '!=', $id)
                    ->lockForUpdate()
                    ->update([
                        'is_default' => false,
                        'updated_at' => now(),
                    ]);
            }

            DB::table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('id', $id)
                ->update([
                    'is_default' => $newIsDefault,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            return DB::table('branch_warehouse')->where('id', $id)->first();
        });

        return ApiResponse::success($updated, 'Relasi cabang dan gudang berhasil diperbarui.');
    }

    /**
     * Lepaskan Relasi Gudang dari Cabang (tanpa menghapus gudang)
     * DELETE /api/v2/inventory/branch-warehouses/{id}
     */
    public function detachBranchWarehouse(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $mapping = DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$mapping) {
            return ApiResponse::error(
                title: 'Relasi Tidak Ditemukan',
                message: 'Relasi cabang dan gudang tidak ditemukan pada toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BRANCH_WAREHOUSE_NOT_FOUND'
            );
        }

        if ($user instanceof User && !$user->canAccessBranch((int) $mapping->branch_id, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melepaskan relasi gudang pada cabang ini.');
        }

        // Lindungi cabang aktif agar tidak kehilangan gudang aktif terakhirnya
        $branchIsActive = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $mapping->branch_id)
            ->where('status', 'active')
            ->exists();

        if ($branchIsActive && $mapping->status === 'active') {
            $remainingActiveCount = DB::table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $mapping->branch_id)
                ->where('status', 'active')
                ->where('id', '!=', $id)
                ->count();

            if ($remainingActiveCount === 0) {
                return ApiResponse::error(
                    title: 'Gudang Aktif Terakhir Dilindungi',
                    message: 'Cabang aktif minimal harus memiliki satu gudang aktif untuk operasional POS.',
                    statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                    errorCode: 'ERR_LAST_BRANCH_WAREHOUSE'
                );
            }
        }

        DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->delete();

        return ApiResponse::success(['id' => $id], 'Relasi gudang berhasil dilepaskan dari cabang.');
    }

    /**
     * Riwayat Transfer Stok Antar Gudang
     * GET /api/v2/inventory/transfers
     */
    public function transfers(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $allowedWarehouseIds = $this->resolveAllowedWarehouseIds($request, $tenantId);

        $query = StockTransfer::withoutGlobalScopes()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if ($allowedWarehouseIds !== null) {
            if (empty($allowedWarehouseIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($allowedWarehouseIds) {
                    $q->whereIn('source_warehouse_id', $allowedWarehouseIds)
                        ->orWhereIn('destination_warehouse_id', $allowedWarehouseIds);
                });
            }
        }

        $transfers = $query->paginate(20);

        return ApiResponse::success($transfers, 'Daftar transfer stok antar gudang.');
    }

    /**
     * Eksekusi Transfer Stok Antar Gudang
     * POST /api/v2/inventory/transfers
     */
    public function createTransfer(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'integer'],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $sourceWarehouse = $this->resolveAccessibleActiveWarehouse(
            $request,
            $tenantId,
            (int) $validated['source_warehouse_id'],
            'asal'
        );

        // Gudang tujuan cukup aktif dan milik tenant yang sama agar manajer cabang dapat mengirim transfer lintas cabang (AUD3-MED-04)
        $destWarehouse = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $validated['destination_warehouse_id'])
            ->where('status', 'active')
            ->first();

        if (!$destWarehouse) {
            return ApiResponse::error(
                title: 'Gudang Tujuan Tidak Valid',
                message: 'Gudang tujuan tidak ditemukan atau tidak aktif pada tenant ini.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVALID_DEST_WAREHOUSE'
            );
        }

        $transfer = $this->inventoryService->createStockTransfer(
            tenantId: $tenantId,
            sourceWarehouseId: (int) $sourceWarehouse->id,
            destWarehouseId: (int) $destWarehouse->id,
            items: $validated['items'],
            notes: $validated['notes'] ?? null,
            userId: $user?->id
        );

        return ApiResponse::success($transfer, 'Draft transfer stok antar gudang berhasil dibuat.', Response::HTTP_CREATED);
    }

    /**
     * Detail Transfer Stok Antar Gudang beserta Riwayat Penerimaan
     * GET /api/v2/inventory/transfers/{id}
     */
    public function showTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $transfer = StockTransfer::withoutGlobalScopes()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product'])
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($user instanceof User) {
            $canSource = $user->canAccessWarehouse((int) $transfer->source_warehouse_id, null, $tenantId);
            $canDest = $user->canAccessWarehouse((int) $transfer->destination_warehouse_id, null, $tenantId);
            if (!$canSource && !$canDest) {
                abort(403, 'Anda tidak memiliki hak akses untuk melihat transfer ini.');
            }
        }

        $receipts = DB::table('stock_transfer_receipts as str')
            ->leftJoin('users as u', 'u.id', '=', 'str.received_by_user_id')
            ->where('str.tenant_id', $tenantId)
            ->where('str.stock_transfer_id', $transfer->id)
            ->orderByDesc('str.id')
            ->get([
                'str.*',
                'u.name as received_by_name',
            ]);

        $payload = $transfer->toArray();
        $payload['receipts'] = $receipts;

        return ApiResponse::success($payload, 'Detail transfer stok antar gudang.');
    }

    /**
     * Setujui Transfer Stok (Draft -> Approved)
     * POST /api/v2/inventory/transfers/{id}/approve
     */
    public function approveTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $hasOperationalRole = PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin', 'supervisor'], $tenantId);
        if ($user instanceof User && !$hasOperationalRole) {
            abort(403, 'Hanya Admin, Supervisor, atau Pemilik yang berwenang menyetujui transfer stok.');
        }

        $transfer = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($user instanceof User) {
            $canSource = $user->canAccessWarehouse((int) $transfer->source_warehouse_id, null, $tenantId);
            $canDest = $user->canAccessWarehouse((int) $transfer->destination_warehouse_id, null, $tenantId);
            if (!$canSource && !$canDest) {
                abort(403, 'Anda tidak memiliki hak akses pada gudang sumber maupun tujuan transfer ini.');
            }
        }

        $updated = $this->inventoryService->approveTransfer($tenantId, $id, $user?->id);

        return ApiResponse::success($updated, 'Transfer stok berhasil disetujui.');
    }

    /**
     * Kirim Barang Transfer (Approved -> In Transit, memotong stok gudang sumber)
     * POST /api/v2/inventory/transfers/{id}/ship
     */
    public function shipTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $transfer = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        $this->resolveAccessibleWarehouse($request, $tenantId, (int) $transfer->source_warehouse_id, 'sumber', true);

        $updated = $this->inventoryService->shipTransfer($tenantId, $id, $user?->id);

        return ApiResponse::success($updated, 'Barang transfer telah dikirim (In Transit) dan stok gudang sumber telah dikurangi.');
    }

    /**
     * Terima Barang Transfer (In Transit / Partially Received -> Partially Received / Completed)
     * POST /api/v2/inventory/transfers/{id}/receive
     */
    public function receiveTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $validated = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.product_variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.received_qty' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $transfer = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        $this->resolveAccessibleWarehouse($request, $tenantId, (int) $transfer->destination_warehouse_id, 'tujuan', true);

        $updated = $this->inventoryService->receiveTransfer(
            tenantId: $tenantId,
            transferId: $id,
            receivedItems: $validated['items'] ?? [],
            userId: $user?->id,
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success($updated, 'Penerimaan barang transfer berhasil dicatat dan stok gudang tujuan diperbarui.');
    }

    /**
     * Batalkan Transfer (Draft / Approved -> Cancelled)
     * POST /api/v2/inventory/transfers/{id}/cancel
     */
    public function cancelTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $transfer = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($user instanceof User) {
            $canSource = $user->canAccessWarehouse((int) $transfer->source_warehouse_id, null, $tenantId);
            $canDest = $user->canAccessWarehouse((int) $transfer->destination_warehouse_id, null, $tenantId);
            if (!$canSource && !$canDest) {
                abort(403, 'Anda tidak memiliki hak akses untuk membatalkan transfer ini.');
            }
        }

        $updated = $this->inventoryService->cancelTransfer($tenantId, $id, $user?->id, $validated['reason'] ?? null);

        return ApiResponse::success($updated, 'Transfer stok berhasil dibatalkan.');
    }

    /**
     * Peringatan Batas Stok Minimum & Reorder Point
     * GET /api/v2/inventory/alerts/low-stock
     */
    public function lowStockAlerts(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $rawWarehouseId = $request->query('warehouse_id');
        $warehouseId = $rawWarehouseId ? (int) $rawWarehouseId : null;
        $allowedWarehouseIds = null;

        if ($warehouseId !== null && $warehouseId > 0) {
            $this->resolveAccessibleWarehouse($request, $tenantId, $warehouseId, 'peringatan stok', false);
        } else {
            $allowedWarehouseIds = $this->resolveAllowedWarehouseIds($request, $tenantId);
        }

        $alerts = $this->inventoryService->getLowStockAlerts($tenantId, $warehouseId, $allowedWarehouseIds);

        return ApiResponse::success($alerts, 'Daftar produk dengan stok menipis / perlu reorder.');
    }

    /**
     * Konfigurasi Minimum Stok & Reorder Point
     * POST /api/v2/inventory/balances/set-reorder-point
     */
    public function setReorderPoint(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'product_variant_id' => ['required', 'integer'],
            'min_stock_qty' => ['required', 'numeric', 'min:0'],
            'reorder_point_qty' => ['required', 'numeric', 'min:0'],
            'max_stock_qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        $warehouse = $this->resolveAuthorizedWarehouse($request, $tenantId, (int) $validated['warehouse_id']);
        $this->assertTenantVariant($tenantId, (int) $validated['product_variant_id']);

        $balance = $this->inventoryService->updateReorderPoint(
            tenantId: $tenantId,
            warehouseId: (int) $warehouse->id,
            productVariantId: (int) $validated['product_variant_id'],
            minStock: (float) $validated['min_stock_qty'],
            reorderPoint: (float) $validated['reorder_point_qty'],
            maxStock: isset($validated['max_stock_qty']) ? (float) $validated['max_stock_qty'] : null
        );

        return ApiResponse::success($balance, 'Batas stok minimum dan reorder point berhasil diperbarui.');
    }

    /**
     * Daftar Sesi Stok Opname
     * GET /api/v2/inventory/stock-counts
     */
    public function stockCountSessions(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $rawWarehouseId = $request->query('warehouse_id');
        $warehouseId = $rawWarehouseId ? (int) $rawWarehouseId : null;
        $allowedWarehouseIds = null;

        if ($warehouseId !== null && $warehouseId > 0) {
            $this->resolveAccessibleWarehouse($request, $tenantId, $warehouseId, 'opname', false);
        } else {
            $allowedWarehouseIds = $this->resolveAllowedWarehouseIds($request, $tenantId);
        }

        $status = $request->query('status');
        $perPage = (int) ($request->query('per_page', 20));

        $sessions = $this->opnameService->getSessions(
            tenantId: $tenantId,
            warehouseId: $warehouseId,
            status: $status,
            perPage: $perPage,
            allowedWarehouseIds: $allowedWarehouseIds
        );

        return ApiResponse::success($sessions, 'Daftar sesi stok opname berhasil diambil.');
    }

    /**
     * Buka Sesi Baru Stok Opname (Freeze Snapshot)
     * POST /api/v2/inventory/stock-counts
     */
    public function createStockCountSession(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'count_type' => ['nullable', 'string', 'in:full,partial,cyclic'],
            'scheduled_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_blind_count' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer'],
            'variant_ids' => ['nullable', 'array'],
            'variant_ids.*' => ['integer'],
        ]);

        $warehouse = $this->resolveAccessibleActiveWarehouse(
            $request,
            $tenantId,
            (int) $validated['warehouse_id'],
            'opname'
        );

        $session = $this->opnameService->createSession(
            tenantId: $tenantId,
            warehouseId: (int) $warehouse->id,
            countType: $validated['count_type'] ?? 'full',
            scheduledDate: $validated['scheduled_date'] ?? null,
            notes: $validated['notes'] ?? null,
            userId: $user?->id,
            variantIds: $validated['variant_ids'] ?? [],
            isBlindCount: (bool) ($validated['is_blind_count'] ?? false),
            categoryId: !empty($validated['category_id']) ? (int) $validated['category_id'] : null
        );

        return ApiResponse::success($session, 'Sesi stok opname berhasil dibuka dan snapshot stok telah dibekukan.', Response::HTTP_CREATED);
    }

    /**
     * Detail Sesi Stok Opname
     * GET /api/v2/inventory/stock-counts/{id}
     */
    public function showStockCountSession(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $this->authorizeStockCountSessionAccess($request, $tenantId, $id);

        $session = $this->opnameService->getSessionDetail($tenantId, $id);

        return ApiResponse::success($session, 'Detail sesi stok opname berhasil diambil.');
    }

    /**
     * Input / Update Lembar Hasil Hitung Fisik (Count Sheet)
     * PUT /api/v2/inventory/stock-counts/{id}/items
     */
    public function updateStockCountItems(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $this->authorizeStockCountSessionAccess($request, $tenantId, $id);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $session = $this->opnameService->updateCountItems($tenantId, $id, $validated['items']);

        return ApiResponse::success($session, 'Hasil perhitungan fisik stok opname berhasil disimpan.');
    }

    /**
     * Rekonsiliasi & Sesuaikan Selisih Stok Opname (Adjust Variance)
     * POST /api/v2/inventory/stock-counts/{id}/adjust
     */
    public function adjustStockCountSession(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();
        $this->authorizeStockCountSessionAccess($request, $tenantId, $id);

        $result = $this->opnameService->reconcileAndAdjust($tenantId, $id, $user?->id);

        return ApiResponse::success($result, 'Penyesuaian selisih stok opname berhasil diproses dan saldo stok telah diperbarui.');
    }

    private function resolveTenantId(Request $request): int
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

    private function resolveAuthorizedWarehouse(
        Request $request,
        int $tenantId,
        ?int $warehouseId = null,
        ?int $branchIdInput = null
    ): object {
        $user = $request->user();

        $headerBranch = $request->header('X-Branch-ID');
        $branchId = $branchIdInput ?: (($headerBranch && ctype_digit((string) $headerBranch)) ? (int) $headerBranch : null);

        if ($warehouseId !== null && $warehouseId > 0) {
            return $this->resolveAccessibleWarehouse($request, $tenantId, $warehouseId, 'penyesuaian stok', true, $branchId);
        }

        if ($branchId !== null && $branchId > 0) {
            $branchExists = DB::table('branches')
                ->where('id', $branchId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if (!$branchExists) {
                abort(403, 'Cabang tidak valid pada toko aktif.');
            }

            if ($user instanceof User && !$user->canAccessBranch($branchId, $tenantId)) {
                abort(403, 'Anda tidak memiliki hak akses pada cabang ini.');
            }
        } else {
            $resolvedFromUser = $user instanceof User ? $user->resolveActiveBranchId() : null;
            if ($resolvedFromUser) {
                $validUserBranch = DB::table('branches')
                    ->where('id', $resolvedFromUser)
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->exists();
                if ($validUserBranch && $user->canAccessBranch($resolvedFromUser, $tenantId)) {
                    $branchId = $resolvedFromUser;
                }
            }

            if (!$branchId) {
                $accessibleBranches = DB::table('branches')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->orderByDesc('is_main_branch')
                    ->orderBy('id')
                    ->get();

                foreach ($accessibleBranches as $b) {
                    if (!$user instanceof User || $user->canAccessBranch((int) $b->id, $tenantId)) {
                        $branchId = (int) $b->id;
                        break;
                    }
                }
            }
        }

        $warehouse = null;
        if ($branchId) {
            $baseQuery = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', function ($join) {
                    $join->on('w.id', '=', 'bw.warehouse_id')
                        ->on('w.tenant_id', '=', 'bw.tenant_id');
                })
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active');

            if (!(clone $baseQuery)->exists()) {
                abort(422, 'Gudang aktif belum tersedia untuk cabang ini.');
            }

            if ($user instanceof User) {
                $allowedForBranch = $user->accessibleWarehouseIds($tenantId, $branchId);
                if ($allowedForBranch !== null) {
                    if (empty($allowedForBranch)) {
                        abort(403, 'Anda tidak memiliki hak akses gudang pada cabang ini.');
                    }
                    $baseQuery->whereIn('w.id', $allowedForBranch);
                }
            }

            $warehouse = (clone $baseQuery)
                ->orderByDesc('bw.is_default')
                ->orderBy('w.id')
                ->select('w.*')
                ->first();
        } elseif (!$user instanceof User || $user->accessibleWarehouseIds($tenantId) === null) {
            $warehouse = DB::table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
        }

        if (!$warehouse) {
            abort(422, 'Gudang aktif belum tersedia untuk cabang ini.');
        }

        return $warehouse;
    }

    /**
     * Reset status is_default hanya pada cakupan cabang yang sama (atau gudang tanpa cabang).
     */
    private function resetDefaultWarehouseScope(int $tenantId, ?int $branchId, ?int $excludeId = null): void
    {
        $query = Warehouse::withoutGlobalScopes()->where('tenant_id', $tenantId);

        if ($branchId !== null && $branchId > 0) {
            $query->where('branch_id', $branchId);
        } else {
            $query->whereNull('branch_id');
        }

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $query->update(['is_default' => false]);
    }

    /**
     * Pastikan pengguna berhak mengelola gudang pada cabang tertentu (atau gudang lintas cabang bila branch_id null).
     */
    private function validateBranchAccessForWarehouseMutation(Request $request, int $tenantId, ?int $branchId): void
    {
        $user = $request->user();
        if (!$user instanceof User) {
            return;
        }

        if ($branchId !== null && $branchId > 0) {
            if (!$user->canAccessBranch($branchId, $tenantId)) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengelola gudang pada cabang ini.');
            }
            return;
        }

        if ($user->accessibleBranchIds($tenantId) !== null) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola gudang lintas cabang.');
        }
    }

    /**
     * Validasi gudang aktif milik tenant dan hak akses cabang pengguna untuk operasi transfer/opname stok.
     */
    private function resolveAccessibleActiveWarehouse(Request $request, int $tenantId, int $warehouseId, string $label): object
    {
        return $this->resolveAccessibleWarehouse($request, $tenantId, $warehouseId, $label, true);
    }

    /**
     * Validasi gudang milik tenant dan hak akses cabang pengguna.
     */
    private function resolveAccessibleWarehouse(
        Request $request,
        int $tenantId,
        int $warehouseId,
        string $label,
        bool $requireActive = false,
        ?int $branchId = null
    ): object {
        $query = DB::table('warehouses')
            ->where('id', $warehouseId)
            ->where('tenant_id', $tenantId);

        if ($requireActive) {
            $query->where('status', 'active');
        }

        $warehouse = $query->first();

        if (!$warehouse) {
            abort(422, "Gudang {$label} tidak ditemukan atau tidak aktif pada toko ini.");
        }

        $user = $request->user();
        if ($user instanceof User && !$user->canAccessWarehouse($warehouseId, $branchId, $tenantId)) {
            abort(403, "Anda tidak memiliki hak akses pada gudang {$label}.");
        }

        return $warehouse;
    }

    /**
     * Daftar ID gudang yang boleh diakses user pada tenant aktif (null = unrestricted untuk owner/super_admin).
     *
     * @return array<int, int>|null
     */
    private function resolveAllowedWarehouseIds(Request $request, int $tenantId, ?int $branchId = null): ?array
    {
        $user = $request->user();
        if (!$user instanceof User) {
            return null;
        }

        return $user->accessibleWarehouseIds($tenantId, $branchId);
    }

    /**
     * Validasi kepemilikan tenant dan hak akses cabang/gudang pada sesi stok opname.
     */
    private function authorizeStockCountSessionAccess(Request $request, int $tenantId, int $sessionId): StockCount
    {
        $session = StockCount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $sessionId)
            ->firstOrFail();

        $this->resolveAccessibleWarehouse($request, $tenantId, (int) $session->warehouse_id, 'opname', false);

        return $session;
    }

    /**
     * Terapkan pembatasan akses gudang & cabang (termasuk X-Branch-ID) untuk query baca saldo/mutasi stok.
     */
    private function applyWarehouseReadScope(
        Request $request,
        \Illuminate\Database\Eloquent\Builder $query,
        int $tenantId,
        mixed $rawWarehouseId
    ): void {
        $user = $request->user();
        $headerBranchRaw = $request->header('X-Branch-ID');
        $headerBranchId = ($headerBranchRaw !== null && ctype_digit((string) $headerBranchRaw)) ? (int) $headerBranchRaw : 0;

        if ($headerBranchId > 0 && $user instanceof User && !$user->canAccessBranch($headerBranchId, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses pada cabang ini.');
        }

        $warehouseId = ($rawWarehouseId !== null && $rawWarehouseId !== '' && ctype_digit((string) $rawWarehouseId))
            ? (int) $rawWarehouseId
            : 0;

        if ($warehouseId > 0) {
            $warehouse = $this->resolveAccessibleWarehouse(
                $request,
                $tenantId,
                $warehouseId,
                'persediaan',
                true,
                $headerBranchId > 0 ? $headerBranchId : null
            );

            $query->where('warehouse_id', (int) $warehouse->id);
            return;
        }

        $allowedWarehouseIds = $this->resolveAllowedWarehouseIds(
            $request,
            $tenantId,
            $headerBranchId > 0 ? $headerBranchId : null
        );

        if ($allowedWarehouseIds !== null) {
            if (empty($allowedWarehouseIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('warehouse_id', $allowedWarehouseIds);
            }
        }
    }

    private function assertTenantVariant(int $tenantId, int $variantId): object
    {
        $variant = DB::table('product_variants')
            ->where('id', $variantId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$variant) {
            abort(403, 'Varian produk tidak ditemukan atau bukan milik toko aktif.');
        }

        return $variant;
    }
}
