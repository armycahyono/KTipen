<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'sales_returns';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'sale_id',
        'return_number',
        'return_date',
        'reason',
        'refund_amount',
        'refund_method_id',
        'status',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'warehouse_id' => 'integer',
        'sale_id' => 'integer',
        'refund_method_id' => 'integer',
        'user_id' => 'integer',
        'return_date' => 'datetime',
        'refund_amount' => 'decimal:4',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function refundMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'refund_method_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class, 'sales_return_id');
    }
}
