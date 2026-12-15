<?php

namespace App\Modules\SaaS\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantEntitlementOverride extends Model
{
    use BelongsToTenant;
    public const TYPE_FEATURE_GRANT = 'feature_grant';
    public const TYPE_FEATURE_REVOKE = 'feature_revoke';
    public const TYPE_QUOTA_ADJUSTMENT = 'quota_adjustment';

    protected $table = 'tenant_entitlement_overrides';

    protected $fillable = [
        'tenant_id',
        'override_type',
        'target_key',
        'feature_id',
        'value',
        'reason',
        'is_active',
        'starts_at',
        'expires_at',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:4',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'feature_id');
    }
}
