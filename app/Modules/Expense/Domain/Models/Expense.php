<?php

namespace App\Modules\Expense\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'expenses';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'expense_category_id',
        'expense_number',
        'expense_date',
        'amount',
        'payment_method_id',
        'recipient',
        'description',
        'notes',
        'status',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'created_by_user_id',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'expense_category_id' => 'integer',
        'payment_method_id' => 'integer',
        'created_by_user_id' => 'integer',
        'cancelled_by' => 'integer',
        'expense_date' => 'date',
        'cancelled_at' => 'datetime',
        'amount' => 'decimal:4',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
