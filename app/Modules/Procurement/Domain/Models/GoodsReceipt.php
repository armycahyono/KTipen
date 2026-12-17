<?php

namespace App\Modules\Procurement\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoodsReceipt extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'goods_receipts';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'supplier_id',
        'purchase_order_id',
        'receipt_number',
        'receipt_date',
        'delivery_order_number',
        'status',
        'notes',
        'received_by_user_id',
    ];

    protected $casts = [
        'receipt_date' => 'date',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Domain\Models\Warehouse::class, 'warehouse_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class, 'goods_receipt_id');
    }
}
