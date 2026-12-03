<?php

namespace App\Helpers;

use App\Enums\AdminNotificationType;
use App\Jobs\SendFirebaseNotificationsToAdmins;
use App\Models\AdminNotification;

class AdminNotificationHelper
{
    /**
     * Writes the staff bell row and sends it to the staff's browsers (Firebase Web Push): an open page updates its bell, a closed browser
     * shows a system notification when $push is true. $push = false is the bell only.
     *
     * @param AdminNotificationType|string $type a base type, or the type key a feature declared for its staff event
     */
    public static function notify(
        AdminNotificationType|string $type,
        string $title,
        ?string $message = null,
        $model = null,
        ?array $data = [],
        ?int $adminId = null,
        bool $push = true
    ): AdminNotification {
        $typeKey = $type instanceof AdminNotificationType ? $type->value : $type;
        $notification = AdminNotification::create([
            'type' => $typeKey,
            'title' => $title,
            'message' => $message,
            'model_id' => $model?->id,
            'model_type' => $model ? get_class($model) : null,
            'data' => $data ?? [],
            'admin_id' => $adminId,
        ]);

        SendFirebaseNotificationsToAdmins::dispatch($title, $message, $typeKey, $notification->id, ! $push)->onQueue('notification');

        return $notification;
    }

    public static function markAsRead(AdminNotification $notification): void
    {
        $notification->update(['is_read' => true, 'read_at' => now()]);
    }
}
