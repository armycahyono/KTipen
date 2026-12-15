<?php

namespace App\Modules\Sales\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'payment_methods';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'type',
        'is_cash',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'is_cash' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
