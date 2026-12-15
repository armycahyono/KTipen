<?php

namespace App\Modules\Catalog\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListAssignment extends Model
{
    use BelongsToTenant;

    protected $table = 'price_list_assignments';

    protected $fillable = [
        'tenant_id',
        'price_list_id',
        'branch_id',
        'customer_group_id',
        'customer_id',
        'sales_channel_id',
        'priority',
    ];

    protected $casts = [
        'priority' => 'integer',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }
}
