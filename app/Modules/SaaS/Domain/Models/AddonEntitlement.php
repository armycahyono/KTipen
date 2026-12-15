<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddonEntitlement extends Model
{
    public const TYPE_FEATURE = 'feature';
    public const TYPE_QUOTA = 'quota';

    public const TYPES = [
        self::TYPE_FEATURE,
        self::TYPE_QUOTA,
    ];

    protected $table = 'addon_entitlements';

    protected $fillable = [
        'addon_product_id',
        'entitlement_type',
        'feature_id',
        'entitlement_key',
        'entitlement_value',
        'unit',
    ];

    protected $casts = [
        'addon_product_id' => 'integer',
        'feature_id' => 'integer',
        'entitlement_value' => 'float',
    ];

    public function addonProduct(): BelongsTo
    {
        return $this->belongsTo(AddonProduct::class, 'addon_product_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'feature_id');
    }
}
