<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockCount extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'stock_counts';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'count_number',
        'count_type',
        'is_blind_count',
        'status',
        'scheduled_date',
        'snapshot_time',
        'notes',
        'conducted_by_user_id',
        'approved_by_user_id',
    ];

    protected $casts = [
        'is_blind_count' => 'boolean',
        'scheduled_date' => 'date',
        'snapshot_time' => 'datetime',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class, 'stock_count_id');
    }

    public function adjustment(): HasOne
    {
        return $this->hasOne(StockCountAdjustment::class, 'stock_count_id');
    }

    public function conductedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
