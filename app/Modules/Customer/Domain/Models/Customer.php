<?php

namespace App\Modules\Customer\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'customers';

    protected $fillable = [
        'tenant_id',
        'customer_code',
        'name',
        'phone',
        'email',
        'address',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CustomerRecipient::class, 'customer_id');
    }
}
