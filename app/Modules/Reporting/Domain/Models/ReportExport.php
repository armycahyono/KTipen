<?php

namespace App\Modules\Reporting\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportExport extends Model
{
    use BelongsToTenant;

    protected $table = 'report_exports';

    protected $fillable = [
        'tenant_id',
        'report_definition_id',
        'user_id',
        'export_number',
        'format',
        'status',
        'file_path',
        'file_size_bytes',
        'error_message',
        'expires_at',
    ];

    protected $casts = [
        'file_size_bytes' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
