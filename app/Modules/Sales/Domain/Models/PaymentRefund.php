<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRefund extends Model
{
    use BelongsToTenant;

    protected $table = 'payment_refunds';

    protected $fillable = [
        'tenant_id',
        'sale_id',
        'payment_id',
        'refund_number',
        'refund_amount',
        'refund_method',
        'reason',
        'status',
        'approved_by_user_id',
        'created_by_user_id',
    ];

    protected $casts = [
        'refund_amount' => 'decimal:4',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
