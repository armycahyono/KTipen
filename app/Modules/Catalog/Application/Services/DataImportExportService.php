<?php

namespace App\Modules\Catalog\Application\Services;

use App\Core\Support\CsvSpreadsheetHelper;
use App\Modules\Catalog\Domain\Models\PriceList;
use App\Modules\Catalog\Domain\Models\PriceListItem;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductBarcode;
use App\Modules\Catalog\Domain\Models\ProductCategory;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataImportExportService
{
    public const SUPPORTED_ENTITIES = [
        'products',
        'categories',
        'variants',
        'customers',
        'suppliers',
        'opening_stock',
        'customer_price_lists',
    ];

    public function __construct(
        protected InventoryService $inventoryService,
        protected TenantEntitlementService $entitlements
    ) {}

    public function templateHeaders(string $entity): array
    {
        return match ($entity) {
            'products' => ['product_code', 'product_name', 'category_name', 'sku', 'barcode', 'unit_name', 'selling_price', 'cost_price', 'opening_stock', 'is_active'],
            'categories' => ['name', 'slug', 'is_active'],
            'variants' => ['product_code', 'sku', 'variant_name', 'barcode', 'unit_name', 'selling_price', 'is_active'],
            'customers' => ['customer_code', 'name', 'phone', 'email', 'address', 'customer_type'],
            'suppliers' => ['code', 'name', 'phone', 'email', 'address', 'is_active'],
            'opening_stock' => ['sku', 'warehouse_code', 'quantity', 'unit_cost', 'notes'],
            'customer_price_lists' => ['price_list_code', 'price_list_name', 'sku', 'unit_name', 'min_quantity', 'unit_price', 'valid_from', 'valid_until'],
            default => throw new \InvalidArgumentException("Entitas '{$entity}' tidak didukung."),
        };
    }

    public function templateSampleRow(string $entity): array
    {
        return match ($entity) {
            'products' => ['PRD-001', 'Kopi Arabika 250g', 'Minuman', 'SKU-KOPI-250', '8991234567890', 'Pcs', '45000', '30000', '20', '1'],
            'categories' => ['Minuman', 'minuman', '1'],
            'variants' => ['PRD-001', 'SKU-KOPI-500', 'Kemasan 500g', '8991234567891', 'Pcs', '85000', '1'],
            'customers' => ['CUST-001', 'Budi Santoso', '081234567890', 'budi@example.com', 'Jl. Sudirman No. 1', 'retail'],
            'suppliers' => ['SUP-001', 'PT Sumber Makmur', '0215551234', 'sales@sumbermakmur.test', 'Jakarta Barat', '1'],
            'opening_stock' => ['SKU-KOPI-250', 'WH-MAIN', '50', '30000', 'Stok awal'],
            'customer_price_lists' => ['PL-VIP', 'Harga VIP', 'SKU-KOPI-250', 'Pcs', '1', '40000', '', ''],
            default => [],
        };
    }

    public function downloadTemplate(string $entity): StreamedResponse
    {
        $headers = $this->templateHeaders($entity);
        $sample = $this->templateSampleRow($entity);

        return CsvSpreadsheetHelper::streamCsv("template_{$entity}.csv", $headers, function ($out) use ($sample) {
            if (!empty($sample)) {
                fputcsv($out, $sample);
            }
        });
    }

    public function exportCsv(int $tenantId, string $entity, array $filters = []): StreamedResponse
    {
        $headers = $this->templateHeaders($entity);
        $search = trim((string) ($filters['q'] ?? ''));

        return CsvSpreadsheetHelper::streamCsv("export_{$entity}_" . date('Ymd_His') . '.csv', $headers, function ($out) use ($tenantId, $entity, $search, $filters) {
            if ($entity === 'products') {
                $q = DB::table('product_variants as pv')
                    ->join('products as p', 'p.id', '=', 'pv.product_id')
                    ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.product_category_id')
                    ->leftJoin('units as u', 'u.id', '=', 'pv.base_unit_id')
                    ->where('pv.tenant_id', $tenantId)
                    ->whereNull('p.deleted_at')
                    ->whereNull('pv.deleted_at')
                    ->orderBy('p.id');

                if ($search !== '') {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('p.product_name', 'like', "%{$search}%")
                            ->orWhere('p.product_code', 'like', "%{$search}%")
                            ->orWhere('pv.sku', 'like', "%{$search}%");
                    });
                }

                $q->select([
                    'p.product_code',
                    'p.product_name',
                    'pc.name as category_name',
                    'pv.sku',
                    'u.unit_name',
                    'p.is_active',
                    'pv.id as variant_id',
                ])->chunk(500, function ($rows) use ($out, $tenantId) {
                    $vIds = $rows->pluck('variant_id')->all();
                    $barcodes = DB::table('product_barcodes')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $vIds)->where('is_primary', true)->pluck('barcode', 'product_variant_id');
                    $prices = DB::table('price_list_items')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $vIds)->pluck('unit_price', 'product_variant_id');
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                            $r->product_code,
                            $r->product_name,
                            $r->category_name ?? 'Umum',
                            $r->sku,
                            $barcodes[$r->variant_id] ?? '',
                            $r->unit_name ?? 'Pcs',
                            $prices[$r->variant_id] ?? '0',
                            '0',
                            '0',
                            $r->is_active ? '1' : '0',
                        ]));
                    }
                });
            } elseif ($entity === 'categories') {
                DB::table('product_categories')->where('tenant_id', $tenantId)->orderBy('id')->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                            $r->name,
                            $r->slug,
                            ($r->is_active ?? true) ? '1' : '0',
                        ]));
                    }
                });
            } elseif ($entity === 'variants') {
                DB::table('product_variants as pv')
                    ->join('products as p', 'p.id', '=', 'pv.product_id')
                    ->leftJoin('units as u', 'u.id', '=', 'pv.base_unit_id')
                    ->where('pv.tenant_id', $tenantId)
                    ->whereNull('pv.deleted_at')
                    ->orderBy('pv.id')
                    ->select(['p.product_code', 'pv.sku', 'pv.variant_name', 'u.unit_name', 'pv.is_active', 'pv.id as variant_id'])
                    ->chunk(500, function ($rows) use ($out, $tenantId) {
                        $vIds = $rows->pluck('variant_id')->all();
                        $barcodes = DB::table('product_barcodes')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $vIds)->where('is_primary', true)->pluck('barcode', 'product_variant_id');
                        $prices = DB::table('price_list_items')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $vIds)->pluck('unit_price', 'product_variant_id');
                        foreach ($rows as $r) {
                            fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                                $r->product_code,
                                $r->sku,
                                $r->variant_name,
                                $barcodes[$r->variant_id] ?? '',
                                $r->unit_name ?? 'Pcs',
                                $prices[$r->variant_id] ?? '0',
                                $r->is_active ? '1' : '0',
                            ]));
                        }
                    });
            } elseif ($entity === 'customers') {
                $q = DB::table('customers')->where('tenant_id', $tenantId)->whereNull('deleted_at')->orderBy('id');
                if ($search !== '') {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                    });
                }
                $q->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                            $r->customer_code,
                            $r->name,
                            $r->phone ?? '',
                            $r->email ?? '',
                            $r->address ?? '',
                            $r->customer_type ?? 'retail',
                        ]));
                    }
                });
            } elseif ($entity === 'suppliers') {
                $q = DB::table('suppliers')->where('tenant_id', $tenantId)->whereNull('deleted_at')->orderBy('id');
                if ($search !== '') {
                    $q->where('name', 'like', "%{$search}%");
                }
                $q->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                            $r->code,
                            $r->name,
                            $r->phone ?? '',
                            $r->email ?? '',
                            $r->address ?? '',
                            $r->is_active ? '1' : '0',
                        ]));
                    }
                });
            } elseif ($entity === 'opening_stock') {
                $q = DB::table('inventory_balances as ib')
                    ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
                    ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
                    ->leftJoin('inventory_cost_balances as icb', function ($join) {
                        $join->on('icb.product_variant_id', '=', 'ib.product_variant_id')
                            ->on('icb.warehouse_id', '=', 'ib.warehouse_id');
                    })
                    ->where('ib.tenant_id', $tenantId)
                    ->orderBy('ib.id');
                if (!empty($filters['warehouse_id'])) {
                    $q->where('ib.warehouse_id', (int) $filters['warehouse_id']);
                }
                $q->select(['pv.sku', 'w.warehouse_code', 'ib.on_hand_qty', 'icb.moving_average_cost'])
                    ->chunk(500, function ($rows) use ($out) {
                        foreach ($rows as $r) {
                            fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                                $r->sku,
                                $r->warehouse_code,
                                $r->on_hand_qty,
                                $r->moving_average_cost ?? '0',
                                'Export stok saat ini',
                            ]));
                        }
                    });
            } elseif ($entity === 'customer_price_lists') {
                DB::table('price_list_items as pli')
                    ->join('price_lists as pl', 'pl.id', '=', 'pli.price_list_id')
                    ->join('product_variants as pv', 'pv.id', '=', 'pli.product_variant_id')
                    ->leftJoin('units as u', 'u.id', '=', 'pli.unit_id')
                    ->where('pli.tenant_id', $tenantId)
                    ->orderBy('pl.code')
                    ->select(['pl.code', 'pl.name', 'pv.sku', 'u.unit_name', 'pli.min_quantity', 'pli.unit_price', 'pli.valid_from', 'pli.valid_until'])
                    ->chunk(500, function ($rows) use ($out) {
                        foreach ($rows as $r) {
                            fputcsv($out, array_map([CsvSpreadsheetHelper::class, 'sanitizeCell'], [
                                $r->code,
                                $r->name,
                                $r->sku,
                                $r->unit_name ?? 'Pcs',
                                $r->min_quantity,
                                $r->unit_price,
                                $r->valid_from ?? '',
                                $r->valid_until ?? '',
                            ]));
                        }
                    });
            }
        });
    }

    public function previewImport(int $tenantId, string $entity, UploadedFile $file, string $duplicateMode = 'skip'): array
    {
        $parsed = CsvSpreadsheetHelper::parseCsvUpload($file);
        $rows = $parsed['rows'];

        $validatedRows = [];
        $errors = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($rows as $idx => $row) {
            $rowNumber = $idx + 2; // +1 header, 1-indexed
            $rowError = $this->validateRow($tenantId, $entity, $row, $duplicateMode);
            if ($rowError !== null) {
                $invalidCount++;
                $errors[] = ['row' => $rowNumber, 'message' => $rowError, 'data' => $row];
                $validatedRows[] = ['row' => $rowNumber, 'valid' => false, 'error' => $rowError, 'data' => $row];
            } else {
                $validCount++;
                $validatedRows[] = ['row' => $rowNumber, 'valid' => true, 'error' => null, 'data' => $row];
            }
        }

        return [
            'entity' => $entity,
            'total_rows' => count($rows),
            'valid_count' => $validCount,
            'invalid_count' => $invalidCount,
            'duplicate_mode' => $duplicateMode,
            'rows_preview' => array_slice($validatedRows, 0, 100),
            'errors' => $errors,
        ];
    }

    public function executeImport(
        int $tenantId,
        string $entity,
        UploadedFile $file,
        string $duplicateMode = 'skip',
        ?int $userId = null,
        ?int $defaultWarehouseId = null
    ): array {
        $parsed = CsvSpreadsheetHelper::parseCsvUpload($file);
        $rows = $parsed['rows'];

        $summary = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        // Mode reject: validasi seluruh baris dulu sebelum menulis apa pun
        if ($duplicateMode === 'reject') {
            $preErrors = [];
            foreach ($rows as $idx => $row) {
                $err = $this->validateRow($tenantId, $entity, $row, 'reject');
                if ($err !== null) {
                    $preErrors[] = ['row' => $idx + 2, 'message' => $err, 'data' => $row];
                }
            }
            if (!empty($preErrors)) {
                return [
                    'created' => 0,
                    'updated' => 0,
                    'skipped' => 0,
                    'failed' => count($preErrors),
                    'errors' => $preErrors,
                ];
            }
        }

        DB::transaction(function () use ($tenantId, $entity, $rows, $duplicateMode, $userId, $defaultWarehouseId, &$summary) {
            foreach ($rows as $idx => $row) {
                $rowNumber = $idx + 2;
                $err = $this->validateRow($tenantId, $entity, $row, $duplicateMode);
                if ($err !== null) {
                    $summary['failed']++;
                    $summary['errors'][] = ['row' => $rowNumber, 'message' => $err, 'data' => $row];
                    continue;
                }

                $outcome = $this->persistRow($tenantId, $entity, $row, $duplicateMode, $userId, $defaultWarehouseId);
                $summary[$outcome]++;
            }
        });

        return $summary;
    }

    private function validateRow(int $tenantId, string $entity, array $row, string $duplicateMode): ?string
    {
        if ($entity === 'products') {
            if (empty($row['product_name'])) {
                return 'product_name wajib diisi.';
            }
            if (!isset($row['selling_price']) || !is_numeric($row['selling_price']) || (float) $row['selling_price'] < 0) {
                return 'selling_price harus berupa angka >= 0.';
            }
            if ($duplicateMode === 'reject' && !empty($row['sku'])) {
                $exists = DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $row['sku'])->exists();
                if ($exists) {
                    return "SKU '{$row['sku']}' sudah terdaftar (mode tolak duplikat).";
                }
            }
        } elseif ($entity === 'categories') {
            if (empty($row['name'])) {
                return 'name kategori wajib diisi.';
            }
        } elseif ($entity === 'variants') {
            if (empty($row['product_code']) || empty($row['sku']) || empty($row['variant_name'])) {
                return 'product_code, sku, dan variant_name wajib diisi.';
            }
            if (!DB::table('products')->where('tenant_id', $tenantId)->where('product_code', $row['product_code'])->exists()) {
                return "Produk dengan product_code '{$row['product_code']}' tidak ditemukan.";
            }
        } elseif ($entity === 'customers') {
            if (empty($row['name'])) {
                return 'name pelanggan wajib diisi.';
            }
            if ($duplicateMode === 'reject' && !empty($row['customer_code'])) {
                if (DB::table('customers')->where('tenant_id', $tenantId)->where('customer_code', $row['customer_code'])->exists()) {
                    return "customer_code '{$row['customer_code']}' sudah terdaftar.";
                }
            }
        } elseif ($entity === 'suppliers') {
            if (empty($row['code']) || empty($row['name'])) {
                return 'code dan name supplier wajib diisi.';
            }
            if ($duplicateMode === 'reject' && DB::table('suppliers')->where('tenant_id', $tenantId)->where('code', $row['code'])->exists()) {
                return "Kode supplier '{$row['code']}' sudah terdaftar.";
            }
        } elseif ($entity === 'opening_stock') {
            if (empty($row['sku']) || empty($row['warehouse_code'])) {
                return 'sku dan warehouse_code wajib diisi.';
            }
            if (!isset($row['quantity']) || !is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                return 'quantity harus > 0.';
            }
            if (!DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $row['sku'])->exists()) {
                return "SKU '{$row['sku']}' tidak ditemukan.";
            }
            if (!DB::table('warehouses')->where('tenant_id', $tenantId)->where('warehouse_code', $row['warehouse_code'])->where('status', 'active')->exists()) {
                return "Gudang '{$row['warehouse_code']}' tidak ditemukan atau tidak aktif.";
            }
        } elseif ($entity === 'customer_price_lists') {
            if (empty($row['price_list_code']) || empty($row['sku'])) {
                return 'price_list_code dan sku wajib diisi.';
            }
            if (!isset($row['unit_price']) || !is_numeric($row['unit_price']) || (float) $row['unit_price'] <= 0) {
                return 'unit_price harus > 0.';
            }
            if (!DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $row['sku'])->exists()) {
                return "SKU '{$row['sku']}' tidak ditemukan.";
            }
        }

        return null;
    }

    private function persistRow(
        int $tenantId,
        string $entity,
        array $row,
        string $duplicateMode,
        ?int $userId,
        ?int $defaultWarehouseId
    ): string {
        if ($entity === 'categories') {
            $slug = !empty($row['slug']) ? Str::slug($row['slug']) : Str::slug($row['name']);
            $existing = ProductCategory::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('slug', $slug)->first();
            if ($existing) {
                if ($duplicateMode === 'skip') {
                    return 'skipped';
                }
                $existing->update(['name' => $row['name'], 'is_active' => ($row['is_active'] ?? '1') !== '0']);
                return 'updated';
            }
            ProductCategory::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'name' => $row['name'],
                'slug' => $slug,
                'is_active' => ($row['is_active'] ?? '1') !== '0',
            ]);
            return 'created';
        }

        if ($entity === 'customers') {
            $code = !empty($row['customer_code']) ? $row['customer_code'] : ('CUST-' . strtoupper(Str::random(6)));
            $existing = DB::table('customers')->where('tenant_id', $tenantId)->where('customer_code', $code)->first();
            if ($existing) {
                if ($duplicateMode === 'skip') {
                    return 'skipped';
                }
                DB::table('customers')->where('id', $existing->id)->update([
                    'name' => $row['name'],
                    'phone' => $row['phone'] ?? $existing->phone,
                    'email' => $row['email'] ?? $existing->email,
                    'address' => $row['address'] ?? $existing->address,
                    'customer_type' => $row['customer_type'] ?? $existing->customer_type,
                    'updated_at' => now(),
                ]);
                return 'updated';
            }
            DB::table('customers')->insert([
                'tenant_id' => $tenantId,
                'customer_code' => $code,
                'name' => $row['name'],
                'phone' => $row['phone'] ?? null,
                'email' => $row['email'] ?? null,
                'address' => $row['address'] ?? null,
                'customer_type' => $row['customer_type'] ?? 'retail',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return 'created';
        }

        if ($entity === 'suppliers') {
            $existing = DB::table('suppliers')->where('tenant_id', $tenantId)->where('code', $row['code'])->first();
            if ($existing) {
                if ($duplicateMode === 'skip') {
                    return 'skipped';
                }
                DB::table('suppliers')->where('id', $existing->id)->update([
                    'name' => $row['name'],
                    'phone' => $row['phone'] ?? $existing->phone,
                    'email' => $row['email'] ?? $existing->email,
                    'address' => $row['address'] ?? $existing->address,
                    'is_active' => ($row['is_active'] ?? '1') !== '0',
                    'updated_at' => now(),
                ]);
                return 'updated';
            }
            DB::table('suppliers')->insert([
                'tenant_id' => $tenantId,
                'code' => $row['code'],
                'name' => $row['name'],
                'phone' => $row['phone'] ?? null,
                'email' => $row['email'] ?? null,
                'address' => $row['address'] ?? null,
                'is_active' => ($row['is_active'] ?? '1') !== '0',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return 'created';
        }

        if ($entity === 'opening_stock') {
            $variantId = (int) DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $row['sku'])->value('id');
            $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->where('warehouse_code', $row['warehouse_code'])->value('id');
            $cost = isset($row['unit_cost']) && is_numeric($row['unit_cost']) && (float) $row['unit_cost'] > 0 ? (float) $row['unit_cost'] : null;

            $txResult = $this->inventoryService->recordStockIn(
                tenantId: $tenantId,
                warehouseId: $warehouseId,
                productVariantId: $variantId,
                quantity: (float) $row['quantity'],
                unitCost: $cost,
                transactionType: 'adjustment',
                referenceType: 'import_opening_stock',
                referenceId: null,
                userId: $userId,
                notes: $row['notes'] ?: 'Import persediaan awal'
            );
            return 'created';
        }

        if ($entity === 'customer_price_lists') {
            $pl = PriceList::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenantId, 'code' => strtoupper($row['price_list_code'])],
                ['name' => $row['price_list_name'] ?: $row['price_list_code'], 'currency' => 'IDR', 'is_active' => true]
            );
            $variant = DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $row['sku'])->first();
            $unitId = (int) $variant->base_unit_id;
            if (!empty($row['unit_name'])) {
                $foundUnitId = DB::table('units')->where('tenant_id', $tenantId)->where('unit_name', $row['unit_name'])->value('id');
                if ($foundUnitId) {
                    $unitId = (int) $foundUnitId;
                }
            }
            $minQty = isset($row['min_quantity']) && is_numeric($row['min_quantity']) ? max(0.0001, (float) $row['min_quantity']) : 1.0;

            $existing = PriceListItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('price_list_id', $pl->id)
                ->where('product_variant_id', $variant->id)
                ->where('unit_id', $unitId)
                ->where('min_quantity', $minQty)
                ->first();

            if ($existing) {
                if ($duplicateMode === 'skip') {
                    return 'skipped';
                }
                $existing->update([
                    'unit_price' => (float) $row['unit_price'],
                    'valid_from' => !empty($row['valid_from']) ? $row['valid_from'] : null,
                    'valid_until' => !empty($row['valid_until']) ? $row['valid_until'] : null,
                ]);
                return 'updated';
            }

            PriceListItem::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'price_list_id' => $pl->id,
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'min_quantity' => $minQty,
                'unit_price' => (float) $row['unit_price'],
                'valid_from' => !empty($row['valid_from']) ? $row['valid_from'] : null,
                'valid_until' => !empty($row['valid_until']) ? $row['valid_until'] : null,
            ]);
            return 'created';
        }

        // products & variants
        $unitId = $this->resolveOrCreateUnit($tenantId, $row['unit_name'] ?? 'Pcs');
        $basePlId = $this->resolveOrCreateRetailPriceList($tenantId);

        if ($entity === 'variants') {
            $product = Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_code', $row['product_code'])->firstOrFail();
            $existingVar = ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('sku', $row['sku'])->first();
            if ($existingVar) {
                if ($duplicateMode === 'skip') {
                    return 'skipped';
                }
                $existingVar->update([
                    'variant_name' => $row['variant_name'],
                    'base_unit_id' => $unitId,
                    'is_active' => ($row['is_active'] ?? '1') !== '0',
                ]);
                if (isset($row['selling_price']) && is_numeric($row['selling_price'])) {
                    $this->upsertBasePrice($tenantId, $basePlId, $existingVar->id, $unitId, (float) $row['selling_price']);
                }
                return 'updated';
            }
            $variant = ProductVariant::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_id' => $product->id,
                'sku' => $row['sku'],
                'variant_name' => $row['variant_name'],
                'base_unit_id' => $unitId,
                'is_default' => false,
                'is_active' => ($row['is_active'] ?? '1') !== '0',
            ]);
            $product->update(['has_variants' => true]);
            if (!empty($row['barcode'])) {
                ProductBarcode::withoutGlobalScopes()->firstOrCreate(
                    ['tenant_id' => $tenantId, 'barcode' => $row['barcode']],
                    ['product_variant_id' => $variant->id, 'unit_id' => $unitId, 'barcode_type' => 'EAN13', 'is_primary' => true]
                );
            }
            $this->upsertBasePrice($tenantId, $basePlId, $variant->id, $unitId, (float) ($row['selling_price'] ?? 0));
            return 'created';
        }

        // products
        $sku = !empty($row['sku']) ? $row['sku'] : ('SKU-' . strtoupper(Str::random(6)));
        $existingVar = ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('sku', $sku)->first();
        if ($existingVar) {
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }
            Product::withoutGlobalScopes()->where('id', $existingVar->product_id)->update([
                'product_name' => $row['product_name'],
                'is_active' => ($row['is_active'] ?? '1') !== '0',
            ]);
            $this->upsertBasePrice($tenantId, $basePlId, $existingVar->id, $existingVar->base_unit_id, (float) $row['selling_price']);
            return 'updated';
        }

        if ($quotaErr = $this->entitlements->checkQuota($tenantId, 'products')) {
            throw new \RuntimeException($quotaErr['message'] ?? 'Kuota produk paket aktif telah tercapai.');
        }

        $catName = !empty($row['category_name']) ? $row['category_name'] : 'Umum';
        $cat = ProductCategory::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId, 'slug' => Str::slug($catName)],
            ['name' => $catName, 'is_active' => true]
        );
        $pCode = !empty($row['product_code']) ? $row['product_code'] : ('PRD-' . strtoupper(Str::random(6)));
        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $cat->id,
            'product_code' => $pCode,
            'product_name' => $row['product_name'],
            'slug' => Str::slug($row['product_name']) . '-' . strtolower(Str::random(4)),
            'product_type' => 'goods',
            'is_active' => ($row['is_active'] ?? '1') !== '0',
        ]);
        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'sku' => $sku,
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => ($row['is_active'] ?? '1') !== '0',
        ]);
        if (!empty($row['barcode'])) {
            ProductBarcode::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenantId, 'barcode' => $row['barcode']],
                ['product_variant_id' => $variant->id, 'unit_id' => $unitId, 'barcode_type' => 'EAN13', 'is_primary' => true]
            );
        }
        $this->upsertBasePrice($tenantId, $basePlId, $variant->id, $unitId, (float) $row['selling_price']);

        $openingQty = isset($row['opening_stock']) && is_numeric($row['opening_stock']) ? (float) $row['opening_stock'] : 0.0;
        if ($openingQty > 0 && $defaultWarehouseId) {
            $cost = isset($row['cost_price']) && is_numeric($row['cost_price']) && (float) $row['cost_price'] > 0 ? (float) $row['cost_price'] : null;
            $this->inventoryService->recordStockIn($tenantId, $defaultWarehouseId, $variant->id, $openingQty, $cost, 'adjustment', 'import_product', $product->id, $userId, 'Stok awal import produk');
        }

        return 'created';
    }

    private function resolveOrCreateUnit(int $tenantId, string $unitName): int
    {
        $name = trim($unitName) ?: 'Pcs';
        $unitId = DB::table('units')->where('tenant_id', $tenantId)->where('unit_name', $name)->value('id');
        if ($unitId) {
            return (int) $unitId;
        }
        return (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => $name,
            'unit_symbol' => strtolower(substr($name, 0, 5)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function resolveOrCreateRetailPriceList(int $tenantId): int
    {
        $assignedIds = DB::table('price_list_assignments')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNotNull('branch_id')
                    ->orWhereNotNull('customer_id')
                    ->orWhereNotNull('customer_group_id')
                    ->orWhereNotNull('sales_channel_id');
            })
            ->pluck('price_list_id')
            ->all();

        $plId = DB::table('price_lists')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->when(!empty($assignedIds), fn ($q) => $q->whereNotIn('id', $assignedIds))
            ->orderBy('id')
            ->value('id');

        if ($plId) {
            return (int) $plId;
        }

        return (int) DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'PL-RETAIL',
            'name' => 'Harga Eceran Standar',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function upsertBasePrice(int $tenantId, int $priceListId, int $variantId, int $unitId, float $price): void
    {
        PriceListItem::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'price_list_id' => $priceListId,
                'product_variant_id' => $variantId,
                'unit_id' => $unitId,
                'min_quantity' => 1,
            ],
            ['unit_price' => $price]
        );
    }
}
