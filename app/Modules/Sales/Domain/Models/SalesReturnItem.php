<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'sales_return_items';

    protected $fillable = [
        'tenant_id',
        'sales_return_id',
        'sale_item_id',
        'product_id',
        'product_variant_id',
        'quantity',
        'base_quantity',
        'unit_price',
        'unit_cost_snapshot',
        'refund_subtotal',
        'restock',
        'condition_note',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'sales_return_id' => 'integer',
        'sale_item_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'quantity' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'unit_cost_snapshot' => 'decimal:4',
        'refund_subtotal' => 'decimal:4',
        'restock' => 'boolean',
    ];

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
