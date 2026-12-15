<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'payments';

    protected $fillable = [
        'tenant_id',
        'sale_id',
        'payment_method_id',
        'amount',
        'tender_amount',
        'change_amount',
        'reference_number',
        'status',
        'paid_at',
        'user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'sale_id' => 'integer',
        'payment_method_id' => 'integer',
        'user_id' => 'integer',
        'amount' => 'decimal:4',
        'tender_amount' => 'decimal:4',
        'change_amount' => 'decimal:4',
        'paid_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
