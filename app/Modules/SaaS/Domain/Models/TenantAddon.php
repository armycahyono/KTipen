<?php

namespace App\Modules\SaaS\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantAddon extends Model
{
    use BelongsToTenant;
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected $table = 'tenant_addons';

    protected $fillable = [
        'tenant_id',
        'addon_product_id',
        'saas_invoice_id',
        'quantity',
        'status',
        'starts_at',
        'expires_at',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function addonProduct(): BelongsTo
    {
        return $this->belongsTo(AddonProduct::class, 'addon_product_id');
    }
}
