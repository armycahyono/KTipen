<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'stock_opname_items';

    protected $fillable = [
        'tenant_id',
        'stock_opname_id',
        'product_id',
        'product_variant_id',
        'system_qty',
        'counted_qty',
        'difference_qty',
        'unit_cost',
        'notes',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'stock_opname_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'system_qty' => 'decimal:4',
        'counted_qty' => 'decimal:4',
        'difference_qty' => 'decimal:4',
        'unit_cost' => 'decimal:4',
    ];

    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
