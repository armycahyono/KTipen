<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Customer\Domain\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HeldTransaction extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'held_transactions';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_id',
        'user_id',
        'customer_id',
        'hold_code',
        'label',
        'cart_payload',
        'notes',
        'expires_at',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'branch_id' => 'integer',
        'warehouse_id' => 'integer',
        'user_id' => 'integer',
        'customer_id' => 'integer',
        'cart_payload' => 'array',
        'expires_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
