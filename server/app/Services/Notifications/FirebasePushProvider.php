<?php

namespace App\Services\Notifications;

use App\Contracts\PushProvider;

/** Firebase Cloud Messaging: the default provider. The sending itself is FirebaseNotificationService, unchanged. */
final class FirebasePushProvider implements PushProvider
{
    public const KEY = 'firebase';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Firebase Cloud Messaging (FCM)';
    }

    public function configured(): bool
    {
        return FirebaseNotificationService::firebaseProjectId() !== null;
    }

    public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
    {
        return FirebaseNotificationService::send_firebase_notification(
            $tokens,
            $title,
            $body,
            $options['icon'] ?? '',
            $data,
            $options['messageType'] ?? null,
            $options['user'] ?? null,
            $options['action'] ?? '',
            $options['type'] ?? '',
            $options['id'] ?? '',
            $options['notification_type'] ?? 'user_notification',
            isset($options['delivery_ref']) ? (string) $options['delivery_ref'] : null,
        );
    }

    public function settingsView(): ?string
    {
        return 'admin.notification_settings';
    }
}
