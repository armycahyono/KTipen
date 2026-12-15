<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Feature extends Model
{
    public const TYPE_CORE = 'core';
    public const TYPE_PLAN = 'plan';
    public const TYPE_ADDON = 'addon';
    public const TYPE_FUTURE = 'future';

    public const TYPES = [
        self::TYPE_CORE,
        self::TYPE_PLAN,
        self::TYPE_ADDON,
        self::TYPE_FUTURE,
    ];

    protected $table = 'features';

    protected $fillable = [
        'module_id',
        'feature_key',
        'name',
        'description',
        'feature_type',
        'unit',
        'is_core',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'module_id' => 'integer',
        'is_core' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function coreConfiguration(): HasOne
    {
        return $this->hasOne(CoreFeatureConfiguration::class, 'feature_id');
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(
            AddonProduct::class,
            'addon_entitlements',
            'feature_id',
            'addon_product_id'
        )->wherePivot('entitlement_type', AddonEntitlement::TYPE_FEATURE)
         ->withTimestamps();
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(
            SubscriptionPlan::class,
            'plan_features',
            'feature_id',
            'subscription_plan_id'
        )->withPivot('is_enabled')->withTimestamps();
    }
}
