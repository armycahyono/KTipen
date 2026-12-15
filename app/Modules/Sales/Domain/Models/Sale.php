<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Customer\Domain\Models\Customer;
use App\Modules\Inventory\Domain\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'sales';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'cashier_shift_id',
        'customer_id',
        'recipient_id',
        'recipient_name',
        'recipient_phone',
        'recipient_notes',
        'order_type',
        'table_id',
        'table_number',
        'user_id',
        'invoice_number',
        'idempotency_key',
        'idempotency_fingerprint',
        'sale_date',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'grand_total',
        'paid_amount',
        'change_amount',
        'payment_status',
        'status',
        'notes',
        'receipt_snapshot',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'warehouse_id' => 'integer',
        'cashier_shift_id' => 'integer',
        'customer_id' => 'integer',
        'user_id' => 'integer',
        'voided_by' => 'integer',
        'sale_date' => 'datetime',
        'voided_at' => 'datetime',
        'subtotal' => 'decimal:4',
        'discount_amount' => 'decimal:4',
        'tax_amount' => 'decimal:4',
        'grand_total' => 'decimal:4',
        'paid_amount' => 'decimal:4',
        'change_amount' => 'decimal:4',
        'receipt_snapshot' => 'array',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'sale_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class, 'sale_id');
    }
}
