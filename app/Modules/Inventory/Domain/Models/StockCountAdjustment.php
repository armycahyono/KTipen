<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountAdjustment extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_count_adjustments';

    protected $fillable = [
        'tenant_id',
        'stock_count_id',
        'adjustment_number',
        'total_variance_qty',
        'total_variance_cost',
        'status',
        'approved_by_user_id',
    ];

    protected $casts = [
        'total_variance_qty' => 'decimal:6',
        'total_variance_cost' => 'decimal:4',
    ];

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
