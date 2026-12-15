<?php

namespace App\Modules\Catalog\Application\Services;

use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;

/**
 * KTipen Simplified Pricing Resolver.
 *
 * Menggunakan harga jual varian (product_variants.selling_price) dan
 * harga jual opsional per satuan alternatif (product_unit_conversions.selling_price),
 * tanpa kompleksitas 7-tier price list, multi-currency, atau dynamic pricing.
 */
class PricingEngineService
{
    public function resolvePrice(
        int $tenantId,
        int $productVariantId,
        float $quantity = 1.0,
        ?int $unitId = null,
        ?int $branchId = null,
        ?int $customerId = null,
        ?int $customerGroupId = null,
        ?int $salesChannelId = null
    ): array {
        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $productVariantId)
            ->first();

        if (!$variant) {
            return [
                'unit_price' => '0.0000',
                'evaluated_tier' => 'not_found',
                'price_list_id' => null,
                'price_list_name' => null,
                'min_quantity' => 1.0,
                'max_quantity' => null,
            ];
        }

        $resolvedUnitId = $unitId ?? (int) $variant->base_unit_id;
        $basePrice = number_format((float) $variant->selling_price, 4, '.', '');

        if ($resolvedUnitId > 0 && $resolvedUnitId !== (int) $variant->base_unit_id) {
            $conversion = ProductUnitConversion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_id', $variant->product_id)
                ->where('unit_id', $resolvedUnitId)
                ->where('is_active', true)
                ->first();

            if ($conversion) {
                if ($conversion->selling_price !== null) {
                    return [
                        'unit_price' => number_format((float) $conversion->selling_price, 4, '.', ''),
                        'evaluated_tier' => 'unit_conversion_price',
                        'price_list_id' => null,
                        'price_list_name' => 'Harga Satuan Alternatif',
                        'min_quantity' => 1.0,
                        'max_quantity' => null,
                    ];
                }

                $factor = number_format((float) $conversion->conversion_factor, 6, '.', '');
                $computed = function_exists('bcmul')
                    ? bcmul($basePrice, $factor, 4)
                    : number_format((float) $basePrice * (float) $factor, 4, '.', '');

                return [
                    'unit_price' => $computed,
                    'evaluated_tier' => 'unit_conversion_computed',
                    'price_list_id' => null,
                    'price_list_name' => 'Harga Konversi Satuan',
                    'min_quantity' => 1.0,
                    'max_quantity' => null,
                ];
            }
        }

        return [
            'unit_price' => $basePrice,
            'evaluated_tier' => 'variant_selling_price',
            'price_list_id' => null,
            'price_list_name' => 'Harga Jual Standar',
            'min_quantity' => 1.0,
            'max_quantity' => null,
        ];
    }
}
