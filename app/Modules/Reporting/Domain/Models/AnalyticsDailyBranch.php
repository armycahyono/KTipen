<?php

namespace App\Modules\Reporting\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AnalyticsDailyBranch extends Model
{
    use BelongsToTenant;

    protected $table = 'analytics_daily_branches';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'date',
        'footfall',
        'conversion_rate',
        'average_basket_size',
        'total_revenue',
    ];

    protected $casts = [
        'date' => 'date',
        'footfall' => 'integer',
        'conversion_rate' => 'decimal:4',
        'average_basket_size' => 'decimal:4',
        'total_revenue' => 'decimal:4',
    ];
}
