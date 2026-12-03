<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;

final class ChatRealtime
{
    public const BATCH_MAX = 10;

    public const CHANNELS_MAX = 100;

    public static function batch(array $items): void
    {
        $items = array_values(array_filter($items, fn ($i) => $i[0] !== ''));
        if ($items === []) {
            return;
        }

        $connection = Broadcast::connection();

        foreach (array_chunk($items, self::BATCH_MAX) as $chunk) {
            if ($connection instanceof PusherBroadcaster) {
                $connection->getPusher()->triggerBatch(array_map(function (array $i): array {
                    $item = ['channel' => $i[0], 'name' => $i[1], 'data' => $i[2]];
                    if (! empty($i[3])) {
                        $item['socket_id'] = (string) $i[3];
                    }

                    return $item;
                }, $chunk));

                continue;
            }

            foreach ($chunk as $i) {
                $connection->broadcast([$i[0]], $i[1], $i[2] + (empty($i[3]) ? [] : ['socket' => $i[3]]));
            }
        }
    }

    public static function signalMany(array $channels, string $event, array $data, ?string $socketId = null): void
    {
        if ($channels === []) {
            return;
        }

        $connection = Broadcast::connection();

        if ($connection instanceof PusherBroadcaster) {
            $connection->getPusher()->trigger(array_slice($channels, 0, self::CHANNELS_MAX), $event, $data, $socketId ? ['socket_id' => $socketId] : []);

            return;
        }

        $connection->broadcast(array_slice($channels, 0, self::CHANNELS_MAX), $event, $data);
    }

    public static function listSignal(int $userId, int $roomId, ?int $serverSeq, int $unread): array
    {
        return ['private-user.' . $userId, 'chat-updated', ['chat_room_id' => $roomId, 'server_seq' => $serverSeq, 'unread' => $unread], null];
    }

    public static function name(object|null $channel): string
    {
        return $channel === null ? '' : (string) $channel->name;
    }
}
