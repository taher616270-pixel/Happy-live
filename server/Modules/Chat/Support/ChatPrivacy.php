<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use App\Models\User;
use App\Support\FeatureCalls;

final class ChatPrivacy
{
    public const KIND_HIDE_LAST_SEEN = 20;

    public const KIND_HIDE_READ = 29;

    public const KEY_HIDE_LAST_SEEN = 'hide_last_active';

    public static function hidesLastSeen(User|int $user): bool
    {
        return self::holds(self::KIND_HIDE_LAST_SEEN, $user);
    }

    public static function hidesRead(User|int $user): bool
    {
        return self::holds(self::KIND_HIDE_READ, $user);
    }

    private static function holds(int $kind, User|int $user): bool
    {
        return (bool) FeatureCalls::call('vip.privilege_has', false, $user, $kind);
    }

    public static function statusFor(object $message, ?int $viewerId): ?string
    {
        $status = $message->status ?? null;

        if ($status === 'seen' && ! empty($message->read_hidden) && $viewerId !== null && $viewerId === (int) ($message->user_id ?? 0)) {
            return 'received';
        }

        return $status;
    }

    public static function visibleToWatchlist(array $peerIds): array
    {
        if ($peerIds === [] || ! FeatureCalls::has('vip.privilege_has')) {
            return $peerIds;
        }

        return array_values(array_filter($peerIds, fn ($id): bool => ! self::hidesLastSeen((int) $id)));
    }
}
