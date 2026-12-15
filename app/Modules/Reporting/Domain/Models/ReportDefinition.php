<?php

namespace App\Modules\Reporting\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportDefinition extends Model
{
    use BelongsToTenant;

    protected $table = 'report_definitions';

    protected $fillable = [
        'tenant_id',
        'category_id',
        'code',
        'name',
        'description',
        'data_source',
        'available_formats',
        'parameters_schema',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'available_formats' => 'array',
        'parameters_schema' => 'array',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ReportCategory::class, 'category_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ReportSchedule::class, 'report_definition_id');
    }
}
