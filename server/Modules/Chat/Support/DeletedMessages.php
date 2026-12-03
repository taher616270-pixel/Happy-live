<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

final class DeletedMessages
{
    public static function everyone(object $message): bool
    {
        return (bool) $message->user_1_deleted && (bool) $message->user_2_deleted;
    }

    public static function byViewer(object $message, ?int $viewerId): bool
    {
        if ($viewerId === null) {
            return false;
        }

        return $viewerId === (int) $message->user_id
            ? (bool) $message->user_1_deleted
            : (bool) $message->user_2_deleted;
    }

    public static function goneFor(object $message, ?int $viewerId): bool
    {
        return self::everyone($message) || self::byViewer($message, $viewerId);
    }

    public static function hiddenFrom(object $message, ?int $viewerId): bool
    {
        return self::byViewer($message, $viewerId) && ! self::everyone($message);
    }
}
