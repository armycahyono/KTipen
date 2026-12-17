<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\SaaS\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'warehouses';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'warehouse_code',
        'name',
        'warehouse_type',
        'address',
        'is_default',
        'status',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'warehouse_id');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_warehouse', 'warehouse_id', 'branch_id')
            ->withPivot(['tenant_id', 'is_default', 'status'])
            ->withTimestamps();
    }
}
