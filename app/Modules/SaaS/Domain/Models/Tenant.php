<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use SoftDeletes;

    protected $connection = 'platform';

    protected $table = 'tenants';

    protected $fillable = [
        'tenant_code',
        'name',
        'slug',
        'owner_name',
        'owner_email',
        'owner_phone',
        'owner_user_id',
        'logo_path',
        'timezone',
        'currency',
        'status',
        'settings',
    ];

    protected $casts = [
        'owner_user_id' => 'integer',
        'settings' => 'array',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'tenant_id');
    }

    public function latestSubscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class, 'tenant_id')->latestOfMany('id');
    }
}
