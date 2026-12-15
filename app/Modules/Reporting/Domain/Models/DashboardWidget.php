<?php

namespace App\Modules\Reporting\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardWidget extends Model
{
    protected $table = 'dashboard_widgets';

    protected $fillable = [
        'dashboard_definition_id',
        'widget_code',
        'title',
        'widget_type',
        'data_endpoint',
        'default_width',
        'default_height',
        'default_position_x',
        'default_position_y',
        'config',
    ];

    protected $casts = [
        'config' => 'array',
        'default_width' => 'integer',
        'default_height' => 'integer',
        'default_position_x' => 'integer',
        'default_position_y' => 'integer',
    ];
}
