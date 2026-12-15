<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'stock_transfers';

    protected $fillable = [
        'tenant_id',
        'transfer_number',
        'source_warehouse_id',
        'destination_warehouse_id',
        'status',
        'transfer_date',
        'notes',
        'created_by',
        'approved_by',
        'received_by',
        'posted_by',
        'posted_at',
        'cancelled_at',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'source_warehouse_id' => 'integer',
        'destination_warehouse_id' => 'integer',
        'created_by' => 'integer',
        'posted_by' => 'integer',
        'transfer_date' => 'date',
        'posted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class, 'stock_transfer_id');
    }
}
