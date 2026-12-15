<?php

namespace App\Modules\Reporting\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsDailyProduct extends Model
{
    use BelongsToTenant;

    protected $table = 'analytics_daily_products';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'product_variant_id',
        'date',
        'quantity_sold',
        'gross_sales',
        'discounts',
        'net_sales',
        'cogs',
        'profit',
    ];

    protected $casts = [
        'date' => 'date',
        'quantity_sold' => 'decimal:6',
        'gross_sales' => 'decimal:4',
        'discounts' => 'decimal:4',
        'net_sales' => 'decimal:4',
        'cogs' => 'decimal:4',
        'profit' => 'decimal:4',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
