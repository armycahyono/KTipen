<?php

namespace App\Modules\Procurement\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'purchase_return_items';

    protected $fillable = [
        'tenant_id',
        'purchase_return_id',
        'purchase_order_item_id',
        'product_id',
        'product_variant_id',
        'quantity',
        'base_quantity',
        'unit_cost',
        'subtotal',
        'notes',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'purchase_return_id' => 'integer',
        'purchase_order_item_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'quantity' => 'decimal:4',
        'base_quantity' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'subtotal' => 'decimal:4',
    ];

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class, 'purchase_return_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }
}
