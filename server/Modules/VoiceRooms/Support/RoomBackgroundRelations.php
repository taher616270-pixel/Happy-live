<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use Modules\VoiceRooms\Entities\Room;

/**
 * Room::backgroundImage (the running owner background) exists only while the room-backgrounds add-on is installed (it registers the
 * relation on Room). A list that eager-loads it spreads this, so a base without the add-on loads no relation instead of failing on an
 * unknown one.
 */
final class RoomBackgroundRelations
{
    /** @return list<string> the relation, with no column list of the old requests table (the background comes from the bag now); nothing without the add-on */
    public static function image(): array
    {
        return self::installed() ? ['backgroundImage'] : [];
    }

    /** @return list<string> the bare relation name, for `with([...])` lists that name no columns */
    public static function imageAll(): array
    {
        return self::installed() ? ['backgroundImage'] : [];
    }

    /** @return list<string> the relation reached through the user's `room` (`room.backgroundImage`) */
    public static function viaRoom(): array
    {
        return self::installed() ? ['room.backgroundImage'] : [];
    }

    private static function installed(): bool
    {
        return (new Room())->relationResolver(Room::class, 'backgroundImage') !== null;
    }
}
