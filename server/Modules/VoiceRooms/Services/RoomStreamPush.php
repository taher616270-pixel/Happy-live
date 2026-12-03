<?php

namespace Modules\VoiceRooms\Services;

use Illuminate\Support\Facades\Log;

/** The in-room data frames the rooms push through the stream engine (they lived in the base's Firebase service; moved as they were). */
class RoomStreamPush
{
    /**
     * Fan an in-room data frame to many rooms via the stream engine (replaces the
     * legacy multi-room REST fan-out). Returns an empty array so existing callers
     * that pass the result to GuzzleHttp\Promise\Utils::unwrap() keep working
     * (unwrap([]) is a no-op).
     */
    public static function sendToStreamWithArrayOfRooms($Action, array $RoomIds, $FromUserId, $MessageContent, ?int $exceptRoomId = null, $IsTest = 'false')
    {
        $frame = json_encode([
            'Action'         => $Action,
            'FromUserId'     => $FromUserId,
            'MessageContent' => $MessageContent,
        ]);

        foreach ($RoomIds as $roomId) {
            if ($exceptRoomId && $roomId == $exceptRoomId) continue;
            try {
                dispatch(new \Modules\VoiceRooms\Jobs\PushStreamDataJob((string) $roomId, $frame));
            } catch (\Throwable $e) {
                Log::error('Common::sendToStreamWithArrayOfRooms exception', [
                    'roomId' => $roomId,
                    'error'  => $e->getMessage(),
                ]);
            }
        }

        return [];
    }

    /**
     * Push a batch of in-room data frames to a single room via the stream engine
     * (replaces the legacy batch REST fan-out). Returns an empty array so callers
     * that pass the result to GuzzleHttp\Promise\Utils::unwrap() keep working.
     */
    public static function sendToStream3($Action, $RoomId, $FromUserId, $MessageContents = [], $IsTest = 'false')
    {
        foreach ((array) $MessageContents as $messageContent) {
            try {
                dispatch(new \Modules\VoiceRooms\Jobs\PushStreamDataJob((string) $RoomId, json_encode([
                    'Action'         => $Action,
                    'FromUserId'     => $FromUserId,
                    'MessageContent' => $messageContent,
                ])));
            } catch (\Throwable $e) {
                Log::error('Common::sendToStream3 exception', [
                    'roomId' => $RoomId,
                    'error'  => $e->getMessage(),
                ]);
            }
        }

        return [];
    }
}
