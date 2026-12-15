<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'sale_items';

    protected $fillable = [
        'tenant_id',
        'sale_id',
        'product_id',
        'product_variant_id',
        'product_name_snapshot',
        'sku_snapshot',
        'variant_name_snapshot',
        'unit_id',
        'unit_symbol_snapshot',
        'conversion_factor_snapshot',
        'quantity',
        'base_quantity',
        'unit_price',
        'unit_cost_snapshot',
        'total_cost_snapshot',
        'discount_amount',
        'subtotal',
        'total',
        'notes',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'sale_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'unit_id' => 'integer',
        'conversion_factor_snapshot' => 'decimal:6',
        'quantity' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'unit_cost_snapshot' => 'decimal:4',
        'total_cost_snapshot' => 'decimal:4',
        'discount_amount' => 'decimal:4',
        'subtotal' => 'decimal:4',
        'total' => 'decimal:4',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
