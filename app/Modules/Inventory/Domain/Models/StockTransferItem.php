<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'stock_transfer_items';

    protected $fillable = [
        'tenant_id',
        'stock_transfer_id',
        'product_variant_id',
        'requested_qty',
        'shipped_qty',
        'received_qty',
        'unit_cost',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'stock_transfer_id' => 'integer',
        'product_variant_id' => 'integer',
        'requested_qty' => 'decimal:4',
        'shipped_qty' => 'decimal:4',
        'received_qty' => 'decimal:4',
        'unit_cost' => 'decimal:4',
    ];

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
