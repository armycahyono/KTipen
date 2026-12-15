<?php

namespace App\Modules\Platform\Domain\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemNotification extends Model
{
    use BelongsToTenant;

    protected $table = 'system_notifications';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'template_id',
        'title',
        'body',
        'category', // sales, inventory, finance, approval, security, system
        'channel', // in_app, email, whatsapp, push
        'action_url',
        'source_type',
        'source_id',
        'is_read',
        'read_at',
        'delivery_status', // pending, sent, delivered, failed
        'sent_at',
        'external_message_id',
        'error_message',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
