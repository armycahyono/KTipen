<?php

namespace App\Modules\Catalog\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'products';

    protected $fillable = [
        'tenant_id',
        'category_id',
        'base_unit_id',
        'product_code',
        'product_name',
        'product_type',
        'description',
        'image_path',
        'track_inventory',
        'is_active',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'category_id' => 'integer',
        'base_unit_id' => 'integer',
        'track_inventory' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id');
    }

    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class, 'product_id')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class, 'product_id');
    }
}
