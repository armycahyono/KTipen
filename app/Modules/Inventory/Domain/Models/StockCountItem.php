<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountItem extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_count_items';

    protected $fillable = [
        'tenant_id',
        'stock_count_id',
        'product_variant_id',
        'warehouse_location_id',
        'system_qty',
        'counted_qty',
        'variance_qty',
        'unit_cost',
        'variance_cost',
        'notes',
    ];

    protected $casts = [
        'system_qty' => 'decimal:6',
        'counted_qty' => 'decimal:6',
        'variance_qty' => 'decimal:6',
        'unit_cost' => 'decimal:4',
        'variance_cost' => 'decimal:4',
    ];

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
