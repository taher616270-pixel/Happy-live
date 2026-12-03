<?php

namespace Modules\VoiceRooms\Support;

use App\Support\UserPayload;

/**
 * May a room be announced to people who are not in it? The app-wide banners (the gift banner on the public `ticker` channel, the special
 * message ticker, the boom countdown on `end.room.boom`) are readable by everybody who opens the app, so they go out for a PUBLIC room only:
 * not one its owner hides (the `hide_room` privilege) and not one with a password. The people inside always get their own in-room frame.
 */
final class PublicRoomAnnouncement
{
    /** @param object|null $owner the room's owner (a User); null reads as an owner who hides nothing */
    public static function allows(bool $hasPassword, ?object $owner): bool
    {
        return ! $hasPassword && ! UserPayload::value(null, 'hide_room', $owner, false);
    }

    /** a room as the gift path sees it (GiftRoom): one whose model cannot be read is NOT announced, we cannot tell who owns it */
    public static function allowsGiftRoom(object $room): bool
    {
        $model = $room->model ?? null;

        return $model !== null && self::allows((bool) $room->hasPassword, $model->owner ?? null);
    }

    /**
     * A queued ticker payload: one that names no room (a greeting video) is for everybody; one that names a room (a special message, a gift
     * banner) goes out for a public room only.
     */
    public static function allowsPayload(array $data): bool
    {
        $roomId = $data['messageContent']['room']['id'] ?? $data['messageContent']['gift']['place_id'] ?? $data['messageContent']['gift']['room_id'] ?? null;
        if ($roomId === null) {
            return true;
        }

        return self::allowsRoom(\Modules\VoiceRooms\Entities\Room::query()->find($roomId));
    }

    public static function allowsRoom(?object $room): bool
    {
        if ($room === null) {
            return false;
        }

        return self::allows((bool) @$room->room_pass, $room->owner ?? null);
    }
}
