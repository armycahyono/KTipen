<?php

namespace App\Modules\Customer\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerRecipient extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'customer_recipients';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'name',
        'phone',
        'address',
        'notes',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
