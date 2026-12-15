<?php

namespace App\Modules\Procurement\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'purchase_order_items';

    protected $fillable = [
        'tenant_id',
        'purchase_order_id',
        'product_id',
        'product_variant_id',
        'product_name_snapshot',
        'sku_snapshot',
        'variant_name_snapshot',
        'unit_id',
        'unit_symbol_snapshot',
        'conversion_factor_snapshot',
        'ordered_qty',
        'base_quantity',
        'received_qty',
        'unit_cost',
        'discount_amount',
        'subtotal',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'purchase_order_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'unit_id' => 'integer',
        'conversion_factor_snapshot' => 'decimal:6',
        'ordered_qty' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'received_qty' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'discount_amount' => 'decimal:4',
        'subtotal' => 'decimal:4',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
