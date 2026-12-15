<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBalance extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'inventory_balances';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'product_variant_id',
        'on_hand_qty',
        'reserved_qty',
        'available_qty',
        'min_stock_qty',
        'reorder_point_qty',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'warehouse_id' => 'integer',
        'product_variant_id' => 'integer',
        'on_hand_qty' => 'decimal:4',
        'reserved_qty' => 'decimal:4',
        'available_qty' => 'decimal:4',
        'min_stock_qty' => 'decimal:4',
        'reorder_point_qty' => 'decimal:4',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
