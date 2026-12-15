<?php

namespace App\Modules\Catalog\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    use BelongsToTenant;

    protected $table = 'price_list_items';

    protected $fillable = [
        'tenant_id',
        'price_list_id',
        'product_variant_id',
        'unit_id',
        'min_quantity',
        'max_quantity',
        'unit_price',
        'valid_from',
        'valid_until',
    ];

    protected $casts = [
        'min_quantity' => 'decimal:4',
        'max_quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
