<?php

namespace App\Modules\Catalog\Application\Services;

use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;

class UnitConversionService
{
    /**
     * Konversi kuantitas dari suatu satuan ke Satuan Dasar (Base Unit) dengan presisi desimal aman.
     */
    public function convertToBaseUnit(int $tenantId, int $productVariantId, int $unitId, float|string $quantity): string
    {
        $qtyStr = $this->normalizeDecimal($quantity, 6);

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $productVariantId)
            ->first();

        if (!$variant || (int) $variant->base_unit_id === $unitId) {
            return $qtyStr;
        }

        $conversion = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $variant->product_id)
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->first();

        if ($conversion && (float) $conversion->conversion_factor > 0) {
            $factorStr = $this->normalizeDecimal((string) $conversion->conversion_factor, 6);
            if (function_exists('bcmul')) {
                return bcmul($qtyStr, $factorStr, 6);
            }

            return number_format((float) $qtyStr * (float) $factorStr, 6, '.', '');
        }

        return $qtyStr;
    }

    /**
     * Konversi kuantitas dari Satuan Dasar (Base Unit) ke satuan alternatif dengan presisi desimal aman.
     */
    public function convertFromBaseUnit(int $tenantId, int $productVariantId, int $targetUnitId, float|string $baseQuantity): string
    {
        $qtyStr = $this->normalizeDecimal($baseQuantity, 6);

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $productVariantId)
            ->first();

        if (!$variant || (int) $variant->base_unit_id === $targetUnitId) {
            return $qtyStr;
        }

        $conversion = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $variant->product_id)
            ->where('unit_id', $targetUnitId)
            ->where('is_active', true)
            ->first();

        if ($conversion && (float) $conversion->conversion_factor > 0) {
            $factorStr = $this->normalizeDecimal((string) $conversion->conversion_factor, 6);
            if (function_exists('bcdiv')) {
                return bcdiv($qtyStr, $factorStr, 6);
            }

            return number_format((float) $qtyStr / (float) $factorStr, 6, '.', '');
        }

        return $qtyStr;
    }

    private function normalizeDecimal(float|string $value, int $scale): string
    {
        $clean = is_string($value) ? trim($value) : (string) $value;
        if (!is_numeric($clean)) {
            return number_format(0, $scale, '.', '');
        }

        return number_format((float) $clean, $scale, '.', '');
    }
}
