<?php

namespace App\Modules\Catalog\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBarcode extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'product_barcodes';

    protected $fillable = [
        'tenant_id',
        'product_variant_id',
        'unit_id',
        'barcode',
        'is_primary',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'product_variant_id' => 'integer',
        'unit_id' => 'integer',
        'is_primary' => 'boolean',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
