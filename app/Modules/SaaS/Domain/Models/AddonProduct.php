<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AddonProduct extends Model
{
    public const TYPE_FUNCTIONAL = 'functional';
    public const TYPE_CAPACITY = 'capacity';

    public const TYPES = [
        self::TYPE_FUNCTIONAL,
        self::TYPE_CAPACITY,
    ];

    protected $table = 'addon_products';

    protected $fillable = [
        'addon_code',
        'name',
        'description',
        'addon_type',
        'unit',
        'price_monthly',
        'price_yearly',
        'is_active',
        'is_sellable',
        'sort_order',
        'metadata',
    ];

    protected $casts = [
        'price_monthly' => 'decimal:4',
        'price_yearly' => 'decimal:4',
        'is_active' => 'boolean',
        'is_sellable' => 'boolean',
        'sort_order' => 'integer',
        'metadata' => 'array',
    ];

    public function entitlements(): HasMany
    {
        return $this->hasMany(AddonEntitlement::class, 'addon_product_id');
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(
            Feature::class,
            'addon_entitlements',
            'addon_product_id',
            'feature_id'
        )->wherePivot('entitlement_type', AddonEntitlement::TYPE_FEATURE)
         ->withTimestamps();
    }

    public function dependencies(): HasMany
    {
        return $this->hasMany(AddonDependency::class, 'addon_product_id');
    }

    public function requiredAddons(): BelongsToMany
    {
        return $this->belongsToMany(
            AddonProduct::class,
            'addon_dependencies',
            'addon_product_id',
            'required_addon_product_id'
        )->withPivot(['dependency_type', 'notes'])
         ->withTimestamps();
    }

    public function dependentAddons(): BelongsToMany
    {
        return $this->belongsToMany(
            AddonProduct::class,
            'addon_dependencies',
            'required_addon_product_id',
            'addon_product_id'
        )->withPivot(['dependency_type', 'notes'])
         ->withTimestamps();
    }
}
