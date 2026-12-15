<?php

namespace App\Modules\Catalog\Application\Services;

class BarcodeLookupService
{
    public function __construct(
        protected ProductService $productService
    ) {}

    /**
     * Cari produk aktif tenant berdasarkan barcode atau SKU.
     */
    public function findByBarcode(
        int $tenantId,
        string $code,
        ?int $branchId = null,
        ?int $customerId = null,
        ?int $warehouseId = null
    ): ?array {
        return $this->productService->findByBarcode($tenantId, $code);
    }
}
