<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryTransaction extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'inventory_transactions';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'transaction_number',
        'transaction_type',
        'reference_type',
        'reference_id',
        'reversed_transaction_id',
        'transaction_date',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'warehouse_id' => 'integer',
        'reference_id' => 'integer',
        'reversed_transaction_id' => 'integer',
        'user_id' => 'integer',
        'transaction_date' => 'datetime',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransactionItem::class, 'inventory_transaction_id');
    }
}
