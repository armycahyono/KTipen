<?php

namespace App\Modules\Procurement\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'supplier_payments';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'purchase_order_id',
        'supplier_id',
        'payment_method_id',
        'payment_number',
        'payment_date',
        'amount',
        'reference_number',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'purchase_order_id' => 'integer',
        'supplier_id' => 'integer',
        'payment_method_id' => 'integer',
        'user_id' => 'integer',
        'payment_date' => 'date',
        'amount' => 'decimal:4',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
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
