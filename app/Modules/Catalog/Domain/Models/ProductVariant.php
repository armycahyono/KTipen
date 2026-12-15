<?php

namespace App\Modules\Catalog\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $connection = 'operational';

    protected $table = 'product_variants';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'base_unit_id',
        'sku',
        'variant_name',
        'is_default',
        'selling_price',
        'cost_price',
        'min_stock_qty',
        'is_active',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'product_id' => 'integer',
        'base_unit_id' => 'integer',
        'is_default' => 'boolean',
        'selling_price' => 'decimal:4',
        'cost_price' => 'decimal:4',
        'min_stock_qty' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_variant_id');
    }

    public function primaryBarcode(): HasOne
    {
        return $this->hasOne(ProductBarcode::class, 'product_variant_id')
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class, 'product_variant_id');
    }
}
