<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransactionItem extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'inventory_transaction_items';

    protected $fillable = [
        'tenant_id',
        'inventory_transaction_id',
        'product_id',
        'product_variant_id',
        'quantity_in',
        'quantity_out',
        'quantity_delta',
        'unit_cost',
        'total_cost',
        'balance_after',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'inventory_transaction_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'quantity_in' => 'decimal:4',
        'quantity_out' => 'decimal:4',
        'quantity_delta' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
        'balance_after' => 'decimal:4',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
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
