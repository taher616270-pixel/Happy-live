<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use Illuminate\Broadcasting\EncryptedPrivateChannel;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ChatChannels
{
    public static function user(int|string|null $userId): PrivateChannel
    {
        return new PrivateChannel('user.' . (int) $userId);
    }

    public static function forPair(int|string $a, int|string $b): EncryptedPrivateChannel
    {
        return new EncryptedPrivateChannel('chat.dm.' . self::pair($a, $b));
    }

    public static function presenceForPair(int|string $a, int|string $b): PresenceChannel
    {
        return new PresenceChannel('chat.dm.' . self::pair($a, $b));
    }

    public static function forRoom(object $room): ?EncryptedPrivateChannel
    {
        $a = (int) ($room->user_id ?? 0);
        $b = (int) ($room->user_id2 ?? 0);

        if ($a > 0 && $b > 0) {
            return self::forPair($a, $b);
        }

        return isset($room->id) && $a === 0 && $b === 0 ? self::forRoomId($room->id) : null;
    }

    public static function forRoomId(int|string $roomId): ?EncryptedPrivateChannel
    {
        $pair = Cache::remember('dm_pair_' . (int) $roomId, now()->addMinutes(30), function () use ($roomId) {
            $room = DB::table('chat_rooms')->select(['user_id', 'user_id2'])->find((int) $roomId);

            return $room === null ? null : [(int) $room->user_id, (int) $room->user_id2];
        });

        return $pair === null ? null : self::forRoom((object) ['user_id' => $pair[0], 'user_id2' => $pair[1]]);
    }

    private static function pair(int|string $a, int|string $b): string
    {
        $a = (int) $a;
        $b = (int) $b;

        return min($a, $b) . '_' . max($a, $b);
    }
}
