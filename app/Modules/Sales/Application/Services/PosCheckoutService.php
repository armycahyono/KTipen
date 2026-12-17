<?php

namespace App\Modules\Sales\Application\Services;

use App\Core\Database\OperationalLock;
use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Catalog\Application\Services\PricingEngineService;
use App\Modules\Catalog\Application\Services\ProductService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Catalog\Domain\Models\Unit;
use App\Modules\Customer\Domain\Models\Customer;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Sales\Domain\Models\CashierShift;
use App\Modules\Sales\Domain\Models\HeldTransaction;
use App\Modules\Sales\Domain\Models\Payment;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PosCheckoutService
{
    public function __construct(
        protected StockLedgerService $ledger,
        protected PricingEngineService $pricingEngine,
        protected ProductService $productService,
        protected KtipenShiftService $shiftService
    ) {}

    public function ensureDefaultPaymentMethods(int $tenantId): Collection
    {
        $existingCodes = PaymentMethod::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->pluck('code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        $defaults = [
            ['code' => 'CASH', 'name' => 'Tunai', 'type' => 'cash', 'is_cash' => true, 'sort_order' => 1],
            ['code' => 'TRANSFER', 'name' => 'Transfer Manual', 'type' => 'bank_transfer', 'is_cash' => false, 'sort_order' => 2],
            ['code' => 'QRIS', 'name' => 'QRIS Statis', 'type' => 'qris', 'is_cash' => false, 'sort_order' => 3],
        ];

        foreach ($defaults as $pm) {
            if (!in_array($pm['code'], $existingCodes, true)) {
                PaymentMethod::withoutGlobalScopes()->create(
                    array_merge($pm, ['tenant_id' => $tenantId, 'is_active' => true])
                );
            }
        }

        return PaymentMethod::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function getPosContext(
        int $tenantId,
        int $userId,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): array {
        $branches = empty($allowedBranchIds)
            ? collect()
            : Branch::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $allowedBranchIds)
                ->where('status', 'active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'address', 'phone', 'is_default']);

        $warehouses = empty($allowedWarehouseIds)
            ? collect()
            : Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $allowedWarehouseIds)
                ->where('status', 'active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'is_default']);

        if ($warehouses->isNotEmpty()) {
            $bwRows = DB::connection('operational')
                ->table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->whereIn('warehouse_id', $warehouses->pluck('id')->all())
                ->where('status', 'active')
                ->get(['branch_id', 'warehouse_id', 'is_default']);

            $warehouses = $warehouses->map(function ($w) use ($bwRows) {
                $links = $bwRows->where('warehouse_id', $w->id);
                $w->setAttribute('branch_ids', $links->pluck('branch_id')->map(fn ($id) => (int) $id)->values()->all());
                $w->setAttribute('default_branch_ids', $links->where('is_default', true)->pluck('branch_id')->map(fn ($id) => (int) $id)->values()->all());
                return $w;
            });
        }

        $activeShift = $this->shiftService->activeShift($tenantId, $userId);
        $paymentMethods = $this->ensureDefaultPaymentMethods($tenantId);

        $tenant = DB::connection('platform')->table('tenants')->where('id', $tenantId)->first(['id', 'name', 'slug']);

        $rawSettings = DB::connection('operational')
            ->table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'store_profile')
            ->pluck('setting_value', 'setting_key');

        $profile = isset($rawSettings['store_profile']) ? (json_decode((string) $rawSettings['store_profile'], true) ?: []) : [];
        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);

        $tables = (empty($allowedBranchIds) || !$posSettings['enable_table_management'])
            ? collect()
            : DB::connection('operational')
                ->table('restaurant_tables')
                ->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $allowedBranchIds)
                ->where('is_active', true)
                ->orderBy('section')
                ->orderBy('table_number')
                ->get(['id', 'branch_id', 'table_number', 'section', 'capacity', 'status', 'current_sale_id']);

        return [
            'store' => [
                'id' => $tenantId,
                'name' => $profile['store_name'] ?? $tenant->name ?? 'KTipen Store',
                'code' => $tenant->slug ?? null,
                'slogan' => $profile['slogan'] ?? null,
                'address' => $profile['store_address'] ?? null,
                'phone' => $profile['store_phone'] ?? null,
                'receipt_footer' => $profile['receipt_footer'] ?? 'Terima kasih telah berbelanja!',
            ],
            'pos_settings' => $posSettings,
            'branches' => $branches,
            'warehouses' => $warehouses,
            'active_shift' => $activeShift,
            'payment_methods' => $paymentMethods,
            'tables' => $tables,
        ];
    }

    public function listTables(int $tenantId, array $allowedBranchIds, ?int $branchId = null): Collection
    {
        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);
        if (!$posSettings['enable_table_management']) {
            return collect();
        }
        if (empty($allowedBranchIds)) {
            return collect();
        }
        if ($branchId !== null && !in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        return DB::connection('operational')
            ->table('restaurant_tables')
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branchId ? [$branchId] : $allowedBranchIds)
            ->where('is_active', true)
            ->orderBy('section')
            ->orderBy('table_number')
            ->get();
    }

    public function createTable(int $tenantId, array $data, array $allowedBranchIds): object
    {
        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);
        if (!$posSettings['enable_table_management']) {
            throw ValidationException::withMessages([
                'table_number' => ['Manajemen Meja belum diaktifkan pada Pengaturan Toko.'],
            ]);
        }

        $branchId = (int) $data['branch_id'];
        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        $tableNumber = trim((string) $data['table_number']);
        $exists = DB::connection('operational')
            ->table('restaurant_tables')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('table_number', $tableNumber)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'table_number' => ["Meja '{$tableNumber}' sudah ada pada cabang ini."],
            ]);
        }

        $id = DB::connection('operational')->table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'table_number' => $tableNumber,
            'section' => trim((string) ($data['section'] ?? 'Utama')) ?: 'Utama',
            'capacity' => max(1, (int) ($data['capacity'] ?? 4)),
            'status' => 'available',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::connection('operational')->table('restaurant_tables')->where('id', $id)->first();
    }

    public function updateTable(int $tenantId, int $tableId, array $data, array $allowedBranchIds): object
    {
        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);
        if (!$posSettings['enable_table_management']) {
            throw ValidationException::withMessages([
                'table_number' => ['Manajemen Meja belum diaktifkan pada Pengaturan Toko.'],
            ]);
        }

        $table = DB::connection('operational')
            ->table('restaurant_tables')
            ->where('tenant_id', $tenantId)
            ->where('id', $tableId)
            ->first();
        if (!$table) {
            abort(404, 'Meja tidak ditemukan.');
        }
        if (!in_array((int) $table->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada meja ini.');
        }

        $update = ['updated_at' => now()];
        if (isset($data['table_number'])) {
            $update['table_number'] = trim((string) $data['table_number']);
        }
        if (isset($data['section'])) {
            $update['section'] = trim((string) $data['section']) ?: 'Utama';
        }
        if (isset($data['capacity'])) {
            $update['capacity'] = max(1, (int) $data['capacity']);
        }
        if (isset($data['status']) && in_array($data['status'], ['available', 'occupied', 'reserved'], true)) {
            $update['status'] = $data['status'];
            if ($data['status'] === 'available') {
                $update['current_sale_id'] = null;
            }
        }
        if (isset($data['is_active'])) {
            $update['is_active'] = (bool) $data['is_active'];
        }

        DB::connection('operational')->table('restaurant_tables')->where('id', $tableId)->update($update);

        return DB::connection('operational')->table('restaurant_tables')->where('id', $tableId)->first();
    }

    public function deleteTable(int $tenantId, int $tableId, array $allowedBranchIds): void
    {
        $posSettings = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);
        if (!$posSettings['enable_table_management']) {
            throw ValidationException::withMessages([
                'table_id' => ['Manajemen Meja belum diaktifkan pada Pengaturan Toko.'],
            ]);
        }

        $table = DB::connection('operational')
            ->table('restaurant_tables')
            ->where('tenant_id', $tenantId)
            ->where('id', $tableId)
            ->first();
        if (!$table) {
            abort(404, 'Meja tidak ditemukan.');
        }
        if (!in_array((int) $table->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada meja ini.');
        }

        DB::connection('operational')->table('restaurant_tables')->where('id', $tableId)->delete();
    }

    public function listPosProducts(
        int $tenantId,
        int $warehouseId,
        array $allowedWarehouseIds,
        array $filters = []
    ): Collection {
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 100)));

        $query = DB::connection('operational')
            ->table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.id', '=', 'pv.base_unit_id')
            ->leftJoin('inventory_balances as ib', function ($join) use ($tenantId, $warehouseId) {
                $join->on('ib.product_variant_id', '=', 'pv.id')
                    ->where('ib.tenant_id', '=', $tenantId)
                    ->where('ib.warehouse_id', '=', $warehouseId);
            })
            ->where('p.tenant_id', $tenantId)
            ->where('pv.tenant_id', $tenantId)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->whereNull('p.deleted_at')
            ->whereNull('pv.deleted_at');

        if ($categoryId !== null) {
            $query->where('p.category_id', $categoryId);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($tenantId, $escaped) {
                $q->where('p.product_name', 'like', "%{$escaped}%")
                    ->orWhere('p.product_code', 'like', "%{$escaped}%")
                    ->orWhere('pv.sku', 'like', "%{$escaped}%")
                    ->orWhere('pv.variant_name', 'like', "%{$escaped}%")
                    ->orWhereExists(function ($sub) use ($tenantId, $escaped) {
                        $sub->selectRaw('1')
                            ->from('product_barcodes')
                            ->whereColumn('product_barcodes.product_variant_id', 'pv.id')
                            ->where('product_barcodes.tenant_id', $tenantId)
                            ->where('product_barcodes.barcode', 'like', "%{$escaped}%");
                    });
            });
        }

        $rows = $query->select([
            'p.id as product_id',
            'p.product_code',
            'p.product_name',
            'p.product_type',
            'p.image_path',
            'p.track_inventory',
            'pc.id as category_id',
            'pc.name as category_name',
            'pv.id as product_variant_id',
            'pv.sku',
            'pv.variant_name',
            'pv.selling_price',
            'u.id as base_unit_id',
            'u.symbol as base_unit_symbol',
            'u.name as base_unit_name',
            DB::raw('COALESCE(ib.on_hand_qty, 0) as stock_on_hand'),
        ])->orderBy('p.product_name')->limit($limit)->get();

        $productIds = $rows->pluck('product_id')->unique()->values()->all();
        $conversions = empty($productIds)
            ? collect()
            : ProductUnitConversion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('product_id', $productIds)
                ->where('is_active', true)
                ->with('unit:id,symbol,name')
                ->get()
                ->groupBy('product_id');

        $variantIds = $rows->pluck('product_variant_id')->unique()->values()->all();
        $barcodes = empty($variantIds)
            ? collect()
            : DB::connection('operational')
                ->table('product_barcodes')
                ->where('tenant_id', $tenantId)
                ->whereIn('product_variant_id', $variantIds)
                ->where('is_primary', true)
                ->pluck('barcode', 'product_variant_id');

        return $rows->map(function ($row) use ($conversions, $barcodes) {
            $isService = $row->product_type === 'service' || !$row->track_inventory;
            $unitConvs = $conversions->get($row->product_id, collect())->map(fn ($c) => [
                'unit_id' => (int) $c->unit_id,
                'unit_symbol' => $c->unit?->symbol,
                'unit_name' => $c->unit?->name,
                'conversion_factor' => (string) $c->conversion_factor,
                'selling_price' => $c->selling_price !== null
                    ? (string) $c->selling_price
                    : $this->ledger->roundDecimal(bcmul((string) $row->selling_price, (string) $c->conversion_factor, 8), 4),
            ])->values()->all();

            return [
                'product_id' => (int) $row->product_id,
                'product_code' => $row->product_code,
                'product_name' => $row->product_name,
                'product_type' => $row->product_type,
                'image_url' => $this->sanitizeProductImageUrl($row->image_path ? (string) $row->image_path : null),
                'track_inventory' => (bool) $row->track_inventory,
                'category_id' => $row->category_id ? (int) $row->category_id : null,
                'category_name' => $row->category_name,
                'product_variant_id' => (int) $row->product_variant_id,
                'sku' => $row->sku,
                'variant_name' => $row->variant_name,
                'barcode' => $barcodes[$row->product_variant_id] ?? null,
                'selling_price' => $this->ledger->toDecimal($row->selling_price, 4),
                'base_unit_id' => $row->base_unit_id ? (int) $row->base_unit_id : null,
                'base_unit_symbol' => $row->base_unit_symbol ?? 'PCS',
                'base_unit_name' => $row->base_unit_name ?? 'Pieces',
                'stock_available' => $isService ? null : $this->ledger->toDecimal($row->stock_on_hand, 4),
                'unit_conversions' => $unitConvs,
            ];
        })->values();
    }

    public function lookupPosBarcode(int $tenantId, int $warehouseId, string $barcode, array $allowedWarehouseIds): ?array
    {
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $found = $this->productService->findByBarcode($tenantId, $barcode);
        if (!$found) {
            return null;
        }

        $isService = ($found['product_type'] ?? 'goods') === 'service' || empty($found['track_inventory']);
        $stock = $isService
            ? null
            : $this->ledger->toDecimal(
                DB::connection('operational')
                    ->table('inventory_balances')
                    ->where('tenant_id', $tenantId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $found['product_variant_id'])
                    ->value('on_hand_qty') ?? 0,
                4
            );

        $found['stock_available'] = $stock;

        return $found;
    }

    /**
     * Proses Checkout POS secara atomik dengan idempotency fingerprint, validasi shift,
     * harga server-side, pemotongan stok StockLedgerService, dan snapshot HPP MAC.
     *
     * @return array{sale: Sale, idempotent_replay: bool}
     */
    public function checkout(
        int $tenantId,
        int $userId,
        array $payload,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canDiscount,
        bool $canViewCost
    ): array {
        $branchId = (int) $payload['branch_id'];
        $warehouseId = (int) $payload['warehouse_id'];
        $rawPayments = is_array($payload['payments'] ?? null) && !empty($payload['payments'])
            ? array_values($payload['payments'])
            : [[
                'payment_method_id' => (int) ($payload['payment_method_id'] ?? 0),
                'tender_amount' => $payload['tender_amount'] ?? null,
                'payment_reference' => $payload['payment_reference'] ?? null,
            ]];
        $idempotencyKey = isset($payload['idempotency_key']) && trim((string) $payload['idempotency_key']) !== ''
            ? trim((string) $payload['idempotency_key'])
            : null;

        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $fingerprint = $this->computePayloadFingerprint($payload);

        $executeCheckout = function () use (
            $tenantId,
            $userId,
            $branchId,
            $warehouseId,
            $rawPayments,
            $idempotencyKey,
            $fingerprint,
            $payload,
            $canDiscount,
            $canViewCost
        ): array {
            // 1. Idempotency check
            if ($idempotencyKey !== null) {
                $existing = Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->with(['items', 'payments.paymentMethod:id,code,name,type,is_cash', 'branch:id,code,name', 'warehouse:id,code,name', 'cashier:id,name', 'customer:id,name,phone'])
                    ->first();

                if ($existing) {
                    if ($existing->idempotency_fingerprint !== null && $existing->idempotency_fingerprint !== $fingerprint) {
                        throw new HttpResponseException(response()->json([
                            'type' => 'about:blank',
                            'title' => 'Konflik Idempotency Key',
                            'status' => Response::HTTP_CONFLICT,
                            'detail' => 'Idempotency key sudah digunakan untuk payload transaksi berbeda.',
                            'error_code' => 'ERR_IDEMPOTENCY_CONFLICT',
                        ], Response::HTTP_CONFLICT));
                    }

                    return [
                        'sale' => $this->maskSaleCostIfNeeded($existing, $canViewCost),
                        'idempotent_replay' => true,
                    ];
                }
            }

            // 2. Active shift resolution & lock
            $shiftQuery = CashierShift::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('status', 'open');

            if (!empty($payload['cashier_shift_id'])) {
                $shiftQuery->where('id', (int) $payload['cashier_shift_id']);
            } else {
                $shiftQuery->where('user_id', $userId);
            }

            $shiftPreview = $shiftQuery->orderByDesc('id')->first();
            if (!$shiftPreview) {
                throw ValidationException::withMessages([
                    'shift' => ['Tidak ada shift kasir aktif pada cabang ini. Silakan buka shift terlebih dahulu sebelum melakukan checkout.'],
                ]);
            }

            return OperationalLock::run("ktipen_shift_{$tenantId}_{$shiftPreview->id}", function () use (
                $tenantId,
                $userId,
                $branchId,
                $warehouseId,
                $rawPayments,
                $idempotencyKey,
                $fingerprint,
                $shiftPreview,
                $payload,
                $canDiscount,
                $canViewCost
            ): array {
                $sale = DB::connection('operational')->transaction(function () use (
                    $tenantId,
                    $userId,
                    $branchId,
                    $warehouseId,
                    $rawPayments,
                    $idempotencyKey,
                    $fingerprint,
                    $shiftPreview,
                    $payload,
                    $canDiscount
                ): Sale {
                    // Re-check shift under row lock
                    $shift = CashierShift::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $shiftPreview->id)
                        ->lockForUpdate()
                        ->first();

                    if (!$shift || $shift->status !== 'open') {
                        throw ValidationException::withMessages([
                            'shift' => ['Shift kasir sudah ditutup dan tidak dapat menerima transaksi baru.'],
                        ]);
                    }

                    // Validate branch & warehouse active
                    $branch = Branch::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $branchId)
                        ->where('status', 'active')
                        ->first();
                    if (!$branch) {
                        throw ValidationException::withMessages(['branch_id' => ['Cabang tidak ditemukan atau nonaktif.']]);
                    }

                    $this->ledger->resolveActiveWarehouse($tenantId, $warehouseId);

                    // Validate optional customer & recipient rules
                    $customer = null;
                    if (!empty($payload['customer_id'])) {
                        $customer = Customer::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('id', (int) $payload['customer_id'])
                            ->first();
                        if (!$customer) {
                            throw ValidationException::withMessages(['customer_id' => ['Pelanggan tidak ditemukan pada tenant ini.']]);
                        }
                    }

                    $posPolicy = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);
                    $recipientMode = (string) ($posPolicy['recipient_mode'] ?? 'optional');

                    $resolvedRecipientId = !empty($payload['recipient_id']) ? (int) $payload['recipient_id'] : null;
                    $resolvedRecipientName = isset($payload['recipient_name']) && trim((string) $payload['recipient_name']) !== ''
                        ? trim((string) $payload['recipient_name'])
                        : null;
                    $resolvedRecipientPhone = isset($payload['recipient_phone']) && trim((string) $payload['recipient_phone']) !== ''
                        ? trim((string) $payload['recipient_phone'])
                        : null;
                    $resolvedRecipientNotes = isset($payload['recipient_notes']) && trim((string) $payload['recipient_notes']) !== ''
                        ? trim((string) $payload['recipient_notes'])
                        : null;

                    if ($resolvedRecipientId !== null) {
                        $recipientRow = DB::connection('operational')
                            ->table('customer_recipients')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $resolvedRecipientId)
                            ->when($customer !== null, fn ($q) => $q->where('customer_id', $customer->id))
                            ->first();
                        if (!$recipientRow) {
                            throw ValidationException::withMessages(['recipient_id' => ['Penerima barang tidak ditemukan pada pelanggan atau tenant ini.']]);
                        }
                        $resolvedRecipientName = $resolvedRecipientName ?? $recipientRow->name;
                        $resolvedRecipientPhone = $resolvedRecipientPhone ?? $recipientRow->phone;
                        $resolvedRecipientNotes = $resolvedRecipientNotes ?? $recipientRow->notes;
                    }

                    if ($recipientMode === 'required' && $resolvedRecipientName === null) {
                        throw ValidationException::withMessages([
                            'recipient_name' => ['Penerima barang wajib dipilih atau diisi sesuai kebijakan toko.'],
                        ]);
                    }

                    // Validasi order_type & meja berdasarkan Operational Settings mandiri
                    $rawOrderType = isset($payload['order_type']) && trim((string) $payload['order_type']) !== ''
                        ? trim((string) $payload['order_type'])
                        : 'pos';
                    if (!in_array($rawOrderType, ['pos', 'dine_in', 'takeaway'], true)) {
                        throw ValidationException::withMessages([
                            'order_type' => ['Jenis pesanan tidak valid.'],
                        ]);
                    }
                    $resolvedOrderType = $rawOrderType;
                    $resolvedTableId = !empty($payload['table_id']) ? (int) $payload['table_id'] : null;
                    $resolvedTableNumber = isset($payload['table_number']) && trim((string) $payload['table_number']) !== ''
                        ? trim((string) $payload['table_number'])
                        : null;

                    if (in_array($resolvedOrderType, ['dine_in', 'takeaway'], true) && empty($posPolicy['enable_dine_in_takeaway'])) {
                        throw ValidationException::withMessages([
                            'order_type' => ['Pilihan pesanan Dine-In / Takeaway belum diaktifkan pada Pengaturan Toko.'],
                        ]);
                    }

                    if (($resolvedTableId !== null || $resolvedTableNumber !== null) && $resolvedOrderType !== 'dine_in') {
                        throw ValidationException::withMessages([
                            'table_id' => ['Meja hanya dapat digunakan untuk jenis pesanan Dine-In.'],
                        ]);
                    }

                    if (($resolvedTableId !== null || $resolvedTableNumber !== null) && empty($posPolicy['enable_table_management'])) {
                        throw ValidationException::withMessages([
                            'table_id' => ['Manajemen Meja belum diaktifkan pada Pengaturan Toko.'],
                        ]);
                    }

                    if ($resolvedTableId !== null) {
                        $tableRow = DB::connection('operational')
                            ->table('restaurant_tables')
                            ->where('tenant_id', $tenantId)
                            ->where('branch_id', $branchId)
                            ->where('id', $resolvedTableId)
                            ->where('is_active', true)
                            ->first();
                        if (!$tableRow) {
                            throw ValidationException::withMessages([
                                'table_id' => ['Meja tidak ditemukan, nonaktif, atau bukan milik cabang ini.'],
                            ]);
                        }
                        if ($resolvedTableNumber !== null && strcasecmp($resolvedTableNumber, (string) $tableRow->table_number) !== 0) {
                            throw ValidationException::withMessages([
                                'table_number' => ['Nomor meja tidak sesuai dengan meja yang dipilih.'],
                            ]);
                        }
                        $resolvedTableNumber = $tableRow->table_number;
                    } elseif ($resolvedTableNumber !== null) {
                        $tableRow = DB::connection('operational')
                            ->table('restaurant_tables')
                            ->where('tenant_id', $tenantId)
                            ->where('branch_id', $branchId)
                            ->where('table_number', $resolvedTableNumber)
                            ->where('is_active', true)
                            ->first();
                        if (!$tableRow) {
                            throw ValidationException::withMessages([
                                'table_number' => ['Nomor meja tidak ditemukan, nonaktif, atau bukan milik cabang ini.'],
                            ]);
                        }
                        $resolvedTableId = (int) $tableRow->id;
                        $resolvedTableNumber = $tableRow->table_number;
                    }

                    // Validate payment methods (supports single & split payment, reject duplicate methods)
                    $resolvedPayments = [];
                    $seenMethodIds = [];
                    foreach ($rawPayments as $idx => $rp) {
                        $pmId = (int) ($rp['payment_method_id'] ?? 0);
                        if (in_array($pmId, $seenMethodIds, true)) {
                            throw ValidationException::withMessages([
                                'payments' => ['Metode pembayaran pada split payment tidak boleh duplikat.'],
                            ]);
                        }
                        $seenMethodIds[] = $pmId;
                        $pm = PaymentMethod::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('id', $pmId)
                            ->where('is_active', true)
                            ->first();
                        if (!$pm) {
                            throw ValidationException::withMessages([
                                'payment_method_id' => ['Metode pembayaran tidak ditemukan atau nonaktif.'],
                            ]);
                        }
                        $resolvedPayments[] = [
                            'method' => $pm,
                            'tender_raw' => $rp['tender_amount'] ?? null,
                            'reference' => isset($rp['payment_reference']) ? trim((string) $rp['payment_reference']) : null,
                        ];
                    }

                    // Prepare & validate items sorted by product_variant_id for deterministic locking
                    $rawItems = $payload['items'] ?? [];
                    if (empty($rawItems)) {
                        throw ValidationException::withMessages(['items' => ['Keranjang belanja tidak boleh kosong.']]);
                    }

                    usort($rawItems, fn ($a, $b) => ((int) ($a['product_variant_id'] ?? 0)) <=> ((int) ($b['product_variant_id'] ?? 0)));

                    $preparedLines = [];
                    $subtotalSum = '0.0000';
                    $itemDiscountSum = '0.0000';

                    foreach ($rawItems as $line) {
                        $variantId = !empty($line['product_variant_id']) ? (int) $line['product_variant_id'] : null;
                        $productId = !empty($line['product_id']) ? (int) $line['product_id'] : null;

                        $variant = $variantId
                            ? ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $variantId)->first()
                            : ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_id', $productId)->orderByDesc('is_default')->orderBy('id')->first();

                        if (!$variant) {
                            throw ValidationException::withMessages(['items' => ['Produk atau varian tidak ditemukan pada tenant ini.']]);
                        }

                        $product = Product::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('id', $variant->product_id)
                            ->first();

                        if (!$product || !$product->is_active || !$variant->is_active) {
                            throw ValidationException::withMessages(['items' => ["Produk '{$product?->product_name}' berstatus nonaktif dan tidak dapat dijual."]]);
                        }

                        $qtyStr = $this->ledger->toDecimal($line['quantity'] ?? 0, 4);
                        if (bccomp($qtyStr, '0', 4) <= 0) {
                            throw ValidationException::withMessages(['items' => ['Kuantitas item harus lebih besar dari nol.']]);
                        }

                        // Resolve unit & conversion factor
                        $unitId = !empty($line['unit_id']) ? (int) $line['unit_id'] : (int) $variant->base_unit_id;
                        $unit = $unitId > 0
                            ? Unit::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $unitId)->first()
                            : null;
                        $factor = '1.000000';

                        if ($unitId > 0 && $variant->base_unit_id && $unitId !== (int) $variant->base_unit_id) {
                            $conv = ProductUnitConversion::withoutGlobalScopes()
                                ->where('tenant_id', $tenantId)
                                ->where('product_id', $product->id)
                                ->where('unit_id', $unitId)
                                ->where('is_active', true)
                                ->first();
                            if (!$conv || bccomp((string) $conv->conversion_factor, '0', 6) <= 0) {
                                throw ValidationException::withMessages(['items' => ["Satuan tidak valid untuk produk '{$product->product_name}'."]]);
                            }
                            $factor = $this->ledger->toDecimal($conv->conversion_factor, 6);
                        }

                        $baseQty = $this->ledger->roundDecimal(bcmul($qtyStr, $factor, 8), 4);

                        // Server-side authoritative selling price
                        $priceInfo = $this->pricingEngine->resolvePrice(
                            tenantId: $tenantId,
                            productVariantId: (int) $variant->id,
                            quantity: (float) $qtyStr,
                            unitId: $unitId ?: null
                        );
                        $unitPrice = $this->ledger->toDecimal($priceInfo['unit_price'], 4);
                        $lineSubtotal = $this->ledger->roundDecimal(bcmul($qtyStr, $unitPrice, 8), 4);

                        // Item discount validation
                        $itemDisc = $this->ledger->toDecimal($line['discount_amount'] ?? 0, 4);
                        if (bccomp($itemDisc, '0', 4) < 0) {
                            throw ValidationException::withMessages(['items' => ['Diskon item tidak boleh negatif.']]);
                        }
                        if (bccomp($itemDisc, '0', 4) > 0 && !$canDiscount) {
                            abort(403, 'Anda tidak memiliki izin untuk memberikan diskon transaksi.');
                        }
                        if (bccomp($itemDisc, $lineSubtotal, 4) > 0) {
                            throw ValidationException::withMessages(['items' => ["Diskon item melebihi subtotal untuk '{$product->product_name}'."]]);
                        }

                        $lineTotal = $this->ledger->roundDecimal(bcsub($lineSubtotal, $itemDisc, 6), 4);
                        $subtotalSum = bcadd($subtotalSum, $lineSubtotal, 4);
                        $itemDiscountSum = bcadd($itemDiscountSum, $itemDisc, 4);

                        $preparedLines[] = [
                            'product' => $product,
                            'variant' => $variant,
                            'unit_id' => $unit?->id,
                            'unit_symbol' => $unit?->symbol ?? 'PCS',
                            'factor' => $factor,
                            'quantity' => $qtyStr,
                            'base_quantity' => $baseQty,
                            'unit_price' => $unitPrice,
                            'discount_amount' => $itemDisc,
                            'subtotal' => $lineSubtotal,
                            'total' => $lineTotal,
                            'notes' => isset($line['notes']) ? trim((string) $line['notes']) : null,
                        ];
                    }

                    // Transaction-level discount (nominal or percentage)
                    $afterItemDisc = bcsub($subtotalSum, $itemDiscountSum, 4);
                    $txDisc = '0.0000';
                    if (!empty($payload['discount_percent'])) {
                        $pct = $this->ledger->toDecimal($payload['discount_percent'], 4);
                        if (bccomp($pct, '0', 4) < 0 || bccomp($pct, '100', 4) > 0) {
                            throw ValidationException::withMessages(['discount_percent' => ['Persentase diskon harus antara 0 hingga 100.']]);
                        }
                        if (bccomp($pct, '0', 4) > 0 && !$canDiscount) {
                            abort(403, 'Anda tidak memiliki izin untuk memberikan diskon transaksi.');
                        }
                        $txDisc = $this->ledger->roundDecimal(bcdiv(bcmul($afterItemDisc, $pct, 8), '100', 8), 4);
                    } elseif (isset($payload['discount_amount']) && $payload['discount_amount'] !== '') {
                        $txDisc = $this->ledger->toDecimal($payload['discount_amount'], 4);
                        if (bccomp($txDisc, '0', 4) < 0) {
                            throw ValidationException::withMessages(['discount_amount' => ['Diskon transaksi tidak boleh negatif.']]);
                        }
                        if (bccomp($txDisc, '0', 4) > 0 && !$canDiscount) {
                            abort(403, 'Anda tidak memiliki izin untuk memberikan diskon transaksi.');
                        }
                    }

                    if (bccomp($txDisc, $afterItemDisc, 4) > 0) {
                        throw ValidationException::withMessages(['discount_amount' => ['Total diskon tidak boleh melebihi subtotal transaksi.']]);
                    }

                    $totalDiscount = bcadd($itemDiscountSum, $txDisc, 4);
                    $netSubtotal = bcsub($subtotalSum, $totalDiscount, 4);

                    // Hitung pajak berdasarkan store_tax_settings milik tenant (nonaktif secara bawaan)
                    $rawTaxSetting = DB::connection('operational')
                        ->table('tenant_settings')
                        ->where('tenant_id', $tenantId)
                        ->where('setting_key', 'store_tax_settings')
                        ->value('setting_value');
                    $taxConfig = $rawTaxSetting ? (json_decode((string) $rawTaxSetting, true) ?: []) : [];
                    $taxEnabled = (bool) ($taxConfig['tax_enabled'] ?? false);
                    $taxRateStr = $this->ledger->toDecimal($taxConfig['tax_rate'] ?? 0, 4);
                    $taxInclusive = (bool) ($taxConfig['tax_inclusive'] ?? false);

                    $taxAmount = '0.0000';
                    $grandTotal = $netSubtotal;
                    if ($taxEnabled && bccomp($taxRateStr, '0', 4) > 0 && bccomp($netSubtotal, '0', 4) > 0) {
                        if ($taxInclusive) {
                            $divisor = bcadd('100', $taxRateStr, 4);
                            $taxAmount = $this->ledger->roundDecimal(bcdiv(bcmul($netSubtotal, $taxRateStr, 8), $divisor, 8), 4);
                            $grandTotal = $netSubtotal;
                        } else {
                            $taxAmount = $this->ledger->roundDecimal(bcdiv(bcmul($netSubtotal, $taxRateStr, 8), '100', 8), 4);
                            $grandTotal = bcadd($netSubtotal, $taxAmount, 4);
                        }
                    }

                    // Payment validation (supports single & split payment)
                    $totalTender = '0.0000';
                    $nonCashTotal = '0.0000';
                    $cashTotal = '0.0000';

                    if (count($resolvedPayments) === 1) {
                        $pm = $resolvedPayments[0]['method'];
                        $tenderRaw = $resolvedPayments[0]['tender_raw'] ?? ($pm->is_cash ? null : $grandTotal);
                        if ($tenderRaw === null || $tenderRaw === '') {
                            throw ValidationException::withMessages(['tender_amount' => ['Nominal uang diterima wajib diisi untuk pembayaran tunai.']]);
                        }
                        $tAmt = $this->ledger->toDecimal($tenderRaw, 4);
                        if (bccomp($tAmt, '0', 4) < 0) {
                            throw ValidationException::withMessages(['tender_amount' => ['Nominal pembayaran tidak boleh negatif.']]);
                        }
                        if ($pm->is_cash) {
                            if (bccomp($tAmt, $grandTotal, 4) < 0) {
                                throw ValidationException::withMessages(['tender_amount' => ["Uang diterima ({$tAmt}) kurang dari total tagihan ({$grandTotal})."]]);
                            }
                            $changeAmount = bcsub($tAmt, $grandTotal, 4);
                        } else {
                            if (bccomp($tAmt, $grandTotal, 4) !== 0) {
                                throw ValidationException::withMessages(['tender_amount' => ['Pembayaran non-tunai harus sesuai dengan grand total dan tidak menghasilkan kembalian.']]);
                            }
                            $changeAmount = '0.0000';
                        }
                        $resolvedPayments[0]['tender_amount'] = $tAmt;
                        $resolvedPayments[0]['allocated_amount'] = $grandTotal;
                        $resolvedPayments[0]['change_amount'] = $changeAmount;
                        $totalTender = $tAmt;
                    } else {
                        foreach ($resolvedPayments as $i => $rp) {
                            $tRaw = $rp['tender_raw'];
                            if ($tRaw === null || $tRaw === '') {
                                throw ValidationException::withMessages(["payments.{$i}.tender_amount" => ['Nominal split payment wajib diisi.']]);
                            }
                            $tAmt = $this->ledger->toDecimal($tRaw, 4);
                            if (bccomp($tAmt, '0', 4) <= 0) {
                                throw ValidationException::withMessages(["payments.{$i}.tender_amount" => ['Nominal split payment harus lebih besar dari nol.']]);
                            }
                            $resolvedPayments[$i]['tender_amount'] = $tAmt;
                            $totalTender = bcadd($totalTender, $tAmt, 4);
                            if ($rp['method']->is_cash) {
                                $cashTotal = bcadd($cashTotal, $tAmt, 4);
                            } else {
                                $nonCashTotal = bcadd($nonCashTotal, $tAmt, 4);
                            }
                        }

                        if (bccomp($totalTender, $grandTotal, 4) < 0) {
                            throw ValidationException::withMessages(['tender_amount' => ["Total pembayaran ({$totalTender}) kurang dari total tagihan ({$grandTotal})."]]);
                        }
                        if (bccomp($nonCashTotal, $grandTotal, 4) > 0) {
                            throw ValidationException::withMessages(['tender_amount' => ['Total pembayaran non-tunai tidak boleh melebihi grand total.']]);
                        }

                        $changeAmount = bcsub($totalTender, $grandTotal, 4);
                        if (bccomp($changeAmount, $cashTotal, 4) > 0) {
                            throw ValidationException::withMessages(['tender_amount' => ['Kembalian tidak boleh melebihi nominal tunai yang diterima.']]);
                        }

                        $remainingChange = $changeAmount;
                        foreach ($resolvedPayments as $i => $rp) {
                            $tAmt = $rp['tender_amount'];
                            if ($rp['method']->is_cash && bccomp($remainingChange, '0', 4) > 0) {
                                $deduct = bccomp($tAmt, $remainingChange, 4) >= 0 ? $remainingChange : $tAmt;
                                $resolvedPayments[$i]['allocated_amount'] = bcsub($tAmt, $deduct, 4);
                                $resolvedPayments[$i]['change_amount'] = $deduct;
                                $remainingChange = bcsub($remainingChange, $deduct, 4);
                            } else {
                                $resolvedPayments[$i]['allocated_amount'] = $tAmt;
                                $resolvedPayments[$i]['change_amount'] = '0.0000';
                            }
                        }
                    }

                    $invoiceNumber = $this->nextInvoiceNumber($tenantId);
                    $cashier = User::on('operational')->find($userId);
                    $tenantRow = DB::connection('platform')->table('tenants')->where('id', $tenantId)->first(['name']);
                    $rawProfile = DB::connection('operational')
                        ->table('tenant_settings')
                        ->where('tenant_id', $tenantId)
                        ->where('setting_key', 'store_profile')
                        ->value('setting_value');
                    $profile = $rawProfile ? (json_decode((string) $rawProfile, true) ?: []) : [];

                    $sale = Sale::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                        'cashier_shift_id' => $shift->id,
                        'customer_id' => $customer?->id,
                        'recipient_id' => $resolvedRecipientId,
                        'recipient_name' => $resolvedRecipientName,
                        'recipient_phone' => $resolvedRecipientPhone,
                        'recipient_notes' => $resolvedRecipientNotes,
                        'order_type' => $resolvedOrderType,
                        'table_id' => $resolvedTableId,
                        'table_number' => $resolvedTableNumber,
                        'user_id' => $userId,
                        'invoice_number' => $invoiceNumber,
                        'idempotency_key' => $idempotencyKey,
                        'idempotency_fingerprint' => $idempotencyKey ? $fingerprint : null,
                        'sale_date' => now(),
                        'subtotal' => $subtotalSum,
                        'discount_amount' => $totalDiscount,
                        'tax_amount' => $taxAmount,
                        'grand_total' => $grandTotal,
                        'paid_amount' => $grandTotal,
                        'change_amount' => $changeAmount,
                        'payment_status' => 'paid',
                        'status' => 'completed',
                        'notes' => isset($payload['notes']) ? trim((string) $payload['notes']) : null,
                    ]);

                    $receiptItems = [];
                    foreach ($preparedLines as $line) {
                        $product = $line['product'];
                        $variant = $line['variant'];
                        $unitCostBase = '0.0000';
                        $totalCostSnapshot = '0.0000';

                        // Stock deduction & MAC snapshot for tracked goods only
                        if ($product->product_type === 'goods' && $product->track_inventory) {
                            $invTx = $this->ledger->postOutWithinTransaction(
                                tenantId: $tenantId,
                                warehouseId: $warehouseId,
                                product: $product,
                                variant: $variant,
                                qtyBase: $line['base_quantity'],
                                movementType: StockMovementType::STOCK_OUT,
                                branchId: $branchId,
                                refType: 'sales',
                                refId: (int) $sale->id,
                                userId: $userId,
                                notes: "Penjualan POS {$invoiceNumber}"
                            );
                            $invItem = $invTx->items->first();
                            $unitCostBase = $this->ledger->toDecimal($invItem?->unit_cost ?? 0, 4);
                            $totalCostSnapshot = $this->ledger->toDecimal($invItem?->total_cost ?? 0, 4);
                        }

                        SaleItem::withoutGlobalScopes()->create([
                            'tenant_id' => $tenantId,
                            'sale_id' => $sale->id,
                            'product_id' => $product->id,
                            'product_variant_id' => $variant->id,
                            'product_name_snapshot' => $product->product_name,
                            'sku_snapshot' => $variant->sku,
                            'variant_name_snapshot' => $variant->variant_name,
                            'unit_id' => $line['unit_id'],
                            'unit_symbol_snapshot' => $line['unit_symbol'],
                            'conversion_factor_snapshot' => $line['factor'],
                            'quantity' => $line['quantity'],
                            'base_quantity' => $line['base_quantity'],
                            'unit_price' => $line['unit_price'],
                            'unit_cost_snapshot' => $unitCostBase,
                            'total_cost_snapshot' => $totalCostSnapshot,
                            'discount_amount' => $line['discount_amount'],
                            'subtotal' => $line['subtotal'],
                            'total' => $line['total'],
                            'notes' => $line['notes'],
                        ]);

                        $receiptItems[] = [
                            'product_name' => $product->product_name,
                            'variant_name' => $variant->variant_name,
                            'sku' => $variant->sku,
                            'quantity' => $line['quantity'],
                            'unit_symbol' => $line['unit_symbol'],
                            'unit_price' => $line['unit_price'],
                            'discount_amount' => $line['discount_amount'],
                            'total' => $line['total'],
                            'notes' => $line['notes'],
                        ];
                    }

                    $splitDetails = [];
                    $paymentLabels = [];
                    foreach ($resolvedPayments as $rp) {
                        Payment::withoutGlobalScopes()->create([
                            'tenant_id' => $tenantId,
                            'sale_id' => $sale->id,
                            'payment_method_id' => $rp['method']->id,
                            'amount' => $rp['allocated_amount'],
                            'tender_amount' => $rp['tender_amount'],
                            'change_amount' => $rp['change_amount'],
                            'reference_number' => $rp['reference'],
                            'status' => 'completed',
                            'paid_at' => now(),
                            'user_id' => $userId,
                        ]);
                        $paymentLabels[] = $rp['method']->name;
                        $splitDetails[] = [
                            'payment_method_id' => (int) $rp['method']->id,
                            'method_name' => $rp['method']->name,
                            'is_cash' => (bool) $rp['method']->is_cash,
                            'amount' => $rp['allocated_amount'],
                            'tender_amount' => $rp['tender_amount'],
                        ];
                    }

                    $paymentLabelCombined = implode(' + ', array_unique($paymentLabels));

                    $receiptSnapshot = [
                        'store_name' => $profile['store_name'] ?? $tenantRow->name ?? 'KTipen Store',
                        'slogan' => $profile['slogan'] ?? null,
                        'store_address' => $profile['store_address'] ?? $branch->address,
                        'store_phone' => $profile['store_phone'] ?? $branch->phone,
                        'branch_name' => $branch->name,
                        'branch_address' => $branch->address,
                        'branch_phone' => $branch->phone,
                        'invoice_number' => $invoiceNumber,
                        'sale_date' => $sale->sale_date->toIso8601String(),
                        'cashier_name' => $cashier?->name ?? 'Kasir',
                        'customer_name' => $customer?->name ?? 'Pelanggan Umum',
                        'customer_phone' => $customer?->phone ?? null,
                        'recipient_name' => $sale->recipient_name,
                        'recipient_phone' => $sale->recipient_phone,
                        'recipient_notes' => $sale->recipient_notes,
                        'order_type' => $sale->order_type,
                        'table_number' => $sale->table_number,
                        'order_note' => $sale->notes,
                        'items' => $receiptItems,
                        'subtotal' => $subtotalSum,
                        'discount_amount' => $totalDiscount,
                        'grand_total' => $grandTotal,
                        'payment_method' => $paymentLabelCombined,
                        'split_details' => count($splitDetails) > 1 ? $splitDetails : [],
                        'tender_amount' => $totalTender,
                        'change_amount' => $changeAmount,
                        'footer_note' => $profile['receipt_footer'] ?? 'Terima kasih telah berbelanja!',
                    ];

                    $sale->update(['receipt_snapshot' => $receiptSnapshot]);

                    $shift->update([
                        'total_sales_amount' => bcadd((string) $shift->total_sales_amount, $grandTotal, 4),
                    ]);

                    if (!empty($sale->table_id)) {
                        DB::connection('operational')
                            ->table('restaurant_tables')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $sale->table_id)
                            ->update([
                                'status' => 'available',
                                'current_sale_id' => null,
                                'updated_at' => now(),
                            ]);
                    }

                    // If completed from held transaction, remove the held draft
                    if (!empty($payload['held_transaction_id'])) {
                        HeldTransaction::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('id', (int) $payload['held_transaction_id'])
                            ->delete();
                    }

                    DB::connection('operational')->table('operational_audit_logs')->insert([
                        'tenant_id' => $tenantId,
                        'branch_id' => $branchId,
                        'user_id' => $userId,
                        'module' => 'sales',
                        'action' => 'SALE_CHECKOUT_COMPLETED',
                        'severity' => 'info',
                        'subject_type' => 'Sale',
                        'subject_id' => $sale->id,
                        'description' => "Checkout POS {$invoiceNumber} sebesar {$grandTotal} ({$paymentLabelCombined}).",
                        'new_values' => json_encode([
                            'invoice_number' => $invoiceNumber,
                            'grand_total' => $grandTotal,
                            'payment_method' => $paymentLabelCombined,
                        ]),
                        'ip_address' => request()?->ip(),
                        'created_at' => now(),
                    ]);

                    return $sale->fresh([
                        'items',
                        'payments.paymentMethod:id,code,name,type,is_cash',
                        'branch:id,code,name',
                        'warehouse:id,code,name',
                        'cashier:id,name',
                        'customer:id,name,phone',
                    ]);
                });

                return [
                    'sale' => $this->maskSaleCostIfNeeded($sale, $canViewCost),
                    'idempotent_replay' => false,
                ];
            });
        };

        if ($idempotencyKey !== null) {
            return OperationalLock::run("ktipen_pos_idemp_{$tenantId}_" . sha1($idempotencyKey), $executeCheckout);
        }

        return $executeCheckout();
    }

    public function maskSaleCostIfNeeded(Sale $sale, bool $canViewCost): Sale
    {
        if (!$canViewCost && $sale->relationLoaded('items')) {
            foreach ($sale->items as $item) {
                $item->setAttribute('unit_cost_snapshot', null);
                $item->setAttribute('total_cost_snapshot', null);
            }
        }

        return $sale;
    }

    private function computePayloadFingerprint(array $payload): string
    {
        $payments = is_array($payload['payments'] ?? null) && !empty($payload['payments'])
            ? collect($payload['payments'])->map(fn ($p) => [
                'payment_method_id' => (int) ($p['payment_method_id'] ?? 0),
                'tender_amount' => isset($p['tender_amount']) ? $this->ledger->toDecimal($p['tender_amount'], 4) : null,
            ])->sortBy('payment_method_id')->values()->all()
            : [[
                'payment_method_id' => (int) ($payload['payment_method_id'] ?? 0),
                'tender_amount' => isset($payload['tender_amount']) ? $this->ledger->toDecimal($payload['tender_amount'], 4) : null,
            ]];

        $canonical = [
            'branch_id' => (int) ($payload['branch_id'] ?? 0),
            'warehouse_id' => (int) ($payload['warehouse_id'] ?? 0),
            'customer_id' => !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null,
            'recipient_id' => !empty($payload['recipient_id']) ? (int) $payload['recipient_id'] : null,
            'recipient_name' => isset($payload['recipient_name']) ? trim((string) $payload['recipient_name']) : null,
            'order_type' => $payload['order_type'] ?? 'pos',
            'table_id' => !empty($payload['table_id']) ? (int) $payload['table_id'] : null,
            'payments' => $payments,
            'discount_amount' => isset($payload['discount_amount']) ? $this->ledger->toDecimal($payload['discount_amount'], 4) : '0.0000',
            'discount_percent' => isset($payload['discount_percent']) ? $this->ledger->toDecimal($payload['discount_percent'], 4) : '0.0000',
            'notes' => isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            'items' => collect($payload['items'] ?? [])->map(fn ($i) => [
                'product_id' => !empty($i['product_id']) ? (int) $i['product_id'] : null,
                'product_variant_id' => !empty($i['product_variant_id']) ? (int) $i['product_variant_id'] : null,
                'unit_id' => !empty($i['unit_id']) ? (int) $i['unit_id'] : null,
                'quantity' => $this->ledger->toDecimal($i['quantity'] ?? 0, 4),
                'discount_amount' => $this->ledger->toDecimal($i['discount_amount'] ?? 0, 4),
                'notes' => isset($i['notes']) ? trim((string) $i['notes']) : null,
            ])->sortBy('product_variant_id')->values()->all(),
        ];

        return hash('sha256', json_encode($canonical));
    }

    private function sanitizeProductImageUrl(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }
        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            return null;
        }
        if (str_starts_with($lower, 'http://') || str_starts_with($lower, 'https://')) {
            return filter_var($trimmed, FILTER_VALIDATE_URL) ? $trimmed : null;
        }
        return asset('storage/' . ltrim($trimmed, '/'));
    }

    private function nextInvoiceNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'sale_invoice')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'sale_invoice',
                'prefix' => 'INV',
                'period_key' => $period,
                'last_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $next = 1;
        } else {
            $next = (int) $seq->last_number + 1;
            DB::connection('operational')->table('document_sequences')->where('id', $seq->id)->update(['last_number' => $next, 'updated_at' => now()]);
        }

        return sprintf('INV-%s-%05d', $period, $next);
    }
}
