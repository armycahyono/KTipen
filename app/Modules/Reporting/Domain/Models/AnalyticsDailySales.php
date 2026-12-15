<?php

namespace App\Modules\Reporting\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AnalyticsDailySales extends Model
{
    use BelongsToTenant;

    protected $table = 'analytics_daily_sales';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'date',
        'total_orders',
        'gross_sales',
        'discounts',
        'taxes',
        'net_sales',
        'cogs',
        'gross_profit',
    ];

    protected $casts = [
        'date' => 'date',
        'total_orders' => 'integer',
        'gross_sales' => 'decimal:4',
        'discounts' => 'decimal:4',
        'taxes' => 'decimal:4',
        'net_sales' => 'decimal:4',
        'cogs' => 'decimal:4',
        'gross_profit' => 'decimal:4',
    ];
}
