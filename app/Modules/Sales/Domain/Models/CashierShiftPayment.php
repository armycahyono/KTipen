<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashierShiftPayment extends Model
{
    use BelongsToTenant;

    protected $table = 'cashier_shift_payments';

    protected $fillable = [
        'tenant_id',
        'cashier_shift_id',
        'payment_method_id',
        'expected_amount',
        'actual_amount',
        'difference',
        'transaction_count',
    ];

    protected $casts = [
        'expected_amount' => 'decimal:4',
        'actual_amount' => 'decimal:4',
        'difference' => 'decimal:4',
        'transaction_count' => 'integer',
    ];

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function cashierShift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }
}
