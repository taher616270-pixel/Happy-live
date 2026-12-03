<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

/**
 * Where a room's own (owner-bought or uploaded) backgrounds come from. The room asks this port and does not know how they are stored,
 * paid for or approved; the room-backgrounds add-on binds the real one over the Null one.
 *
 * A room reads its current background from the room payload (final_room_image); this port is for the three questions the room
 * itself asks: which backgrounds does this user own, put this one on my room, and what is on it right now.
 */
interface RoomBackgroundSource
{
    /** @return list<array{id: int, img: string, expair: int}> the still-valid backgrounds the user owns (empty without the add-on) */
    public function ownedBy(int $userId): array;

    /**
     * Put an owned background on the room (the owner's own, still valid, not taken off by an administrator).
     * A null $backgroundId parks the running one (the owner picked a preset instead).
     *
     * @return string|null the image path now on the room ('' when parked); null when refused (not owned, ended, removed, or no add-on)
     */
    public function applyToRoom(int $roomId, ?int $backgroundId): ?string;

    /** The image of the running owner background of this room, or null (none, or no add-on). */
    public function current(int $roomId): ?string;
}
