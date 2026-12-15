<?php

namespace App\Modules\Platform\Application\Services;

use App\Modules\Platform\Domain\Models\SystemNotification;
use Illuminate\Support\Carbon;

class SystemNotificationService
{
    /**
     * Kirim Notifikasi Sistem ke Pengguna
     */
    public function sendNotification(
        int $tenantId,
        int $userId,
        string $title,
        string $body,
        string $category = 'system', // sales, inventory, finance, approval, security, system
        string $channel = 'in_app', // in_app, email, whatsapp, push
        ?string $actionUrl = null,
        ?string $sourceType = null,
        ?int $sourceId = null
    ): SystemNotification {
        return SystemNotification::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'template_id' => null,
            'title' => $title,
            'body' => $body,
            'category' => $category,
            'channel' => $channel,
            'action_url' => $actionUrl,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'is_read' => false,
            'read_at' => null,
            'delivery_status' => 'sent',
            'sent_at' => Carbon::now(),
            'external_message_id' => null,
            'error_message' => null,
        ]);
    }

    /**
     * Tandai Notifikasi Telah Dibaca
     */
    public function markAsRead(int $tenantId, int $notificationId, int $userId): SystemNotification
    {
        $notification = SystemNotification::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('id', $notificationId)
            ->firstOrFail();

        $notification->is_read = true;
        $notification->read_at = Carbon::now();
        $notification->save();

        return $notification;
    }
}
