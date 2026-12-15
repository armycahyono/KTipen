<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryCostBalance extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'inventory_cost_balances';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'product_variant_id',
        'on_hand_qty',
        'average_unit_cost',
        'total_inventory_value',
        'last_unit_cost',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'warehouse_id' => 'integer',
        'product_variant_id' => 'integer',
        'on_hand_qty' => 'decimal:4',
        'average_unit_cost' => 'decimal:4',
        'total_inventory_value' => 'decimal:4',
        'last_unit_cost' => 'decimal:4',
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
