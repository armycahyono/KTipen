<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'cash_movements';

    protected $fillable = [
        'tenant_id',
        'cashier_shift_id',
        'user_id',
        'type', // cash_in, cash_out
        'amount',
        'reason',
        'notes',
        'movement_time',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'movement_time' => 'datetime',
    ];

    public function cashierShift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
