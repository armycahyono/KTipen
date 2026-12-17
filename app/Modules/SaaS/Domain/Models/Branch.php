<?php

namespace App\Modules\SaaS\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Inventory\Domain\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Branch extends Model
{
    use BelongsToTenant;

    protected $connection = 'operational';

    protected $table = 'branches';

    protected $fillable = [
        'tenant_id',
        'branch_code',
        'name',
        'branch_type',
        'phone',
        'email',
        'address',
        'timezone',
        'is_main_branch',
        'status',
    ];

    protected $casts = [
        'is_main_branch' => 'boolean',
    ];

    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'branch_warehouse', 'branch_id', 'warehouse_id')
            ->withPivot(['tenant_id', 'is_default', 'status'])
            ->withTimestamps();
    }
}
