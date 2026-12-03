<?php

namespace Modules\VoiceRooms\Support;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Log;

/**
 * In-room realtime data channel of the voice rooms (owner 12-01: it was the room_data feature; it is part of the rooms now). The public method
 * surface (sendToStream, sendToStream_2/_4) is the one the call sites of the rooms, gifts, mics, boxes and bans use; every call goes to the
 * stream engine through the rooms' own `rooms.push_stream_data` place.
 *
 * The engine room is addressed by its room name. The legacy callers pass the
 * numeric room id (or, in a few ban/partner cases, a room uid); the engine
 * node resolves both forms (room_name / numid), so the identifier is forwarded
 * as-is. The Action + MessageContent envelope is preserved inside the data frame
 * so the client contract is unchanged.
 *
 * Failure policy: an RTC publish must never break — nor slow — the HTTP request
 * that triggered it (front-proxy 504 protection). Every method swallows its own
 * errors and returns a null-safe value, exactly like the old provider path did, and
 * the HTTP hop itself runs on a queue worker (PushStreamDataJob): a degraded
 * engine held Octane workers for the full send-data timeout per frame before
 * (139 cURL timeouts/24h, 2026-06-12).
 */
final class RoomData
{
    /**
     * Forward an in-room data frame to the stream engine. Single seam used by every
     * public sendToStream* shim below. The publish is queued (fire-and-forget):
     * no shim caller reads the engine response, so nothing may hold the
     * request worker on a slow engine.
     */
    private static function pushRoomData($Action, $RoomId, array $frame, $destinationIdentities = null)
    {
        $roomName = (string) ($RoomId ?? request()->room_id);

        if ($roomName === '') {
            return null;
        }

        // Backend->room frames are sent in the {Action, MessageContent, FromUserId}
        // envelope. The APP's room_message_processor unwraps this envelope
        // (reads result['MessageContent'], json-decodes it, applies
        // receiver_charisma_totals on the server `showGifts` copy, then dispatches
        // banners/etc). The kit's own seat_controller ignores it (reads lowercase
        // `messageContent`), which is correct — only the app consumes server frames.
        // Do NOT unwrap here: stripping the envelope routes the server `showGifts`
        // copy down the client (animation) path, dropping charisma + double-animating.
        $payload = json_encode([
            'Action' => $Action,
            'MessageContent' => $frame['MessageContent'] ?? null,
        ] + $frame);

        try {
            FeatureCalls::call('rooms.push_stream_data', null, $roomName, $payload, $destinationIdentities);
        } catch (\Throwable $e) {
            Log::error('RoomData::pushRoomData exception', [
                'action' => $Action,
                'roomId' => $RoomId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    public static function sendToStream($Action, $RoomId, $FromUserId, $MessageContent, $IsTest = 'false')
    {
        return self::pushRoomData($Action, $RoomId, [
            'FromUserId' => $FromUserId,
            'MessageContent' => $MessageContent,
        ]);
    }

    public static function sendToStream_2($Action, $RoomId, $UserId, $UserName, $MessageContent, $IsTest = 'false')
    {
        return self::pushRoomData($Action, $RoomId, [
            'UserId' => $UserId,
            'UserName' => $UserName,
            'MessageContent' => $MessageContent,
        ]);
    }


    public static function sendToStream_4($Action, $RoomId, $fromUserId, $toUserId, $MessageContent, $IsTest = 'false')
    {
        return self::pushRoomData($Action, $RoomId, [
            'FromUserId' => $fromUserId,
            'MessageContent' => $MessageContent,
        ], $toUserId);
    }
}
