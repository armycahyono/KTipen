<?php

namespace App\Modules\Procurement\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'purchase_returns';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'purchase_order_id',
        'supplier_id',
        'return_number',
        'return_date',
        'reason',
        'total_amount',
        'status',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'warehouse_id' => 'integer',
        'purchase_order_id' => 'integer',
        'supplier_id' => 'integer',
        'user_id' => 'integer',
        'return_date' => 'date',
        'total_amount' => 'decimal:4',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class, 'purchase_return_id');
    }
}
