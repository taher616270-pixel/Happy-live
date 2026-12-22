<?php

declare(strict_types=1);

namespace Modules\RoomBoom\Domain\Services;

/**
 * The room list asks the Room Boom add-on for its open boom and achievement
 * levels. That add-on's package is not in this checkout, so this null
 * presenter answers "none" and the rooms load without it. When the real
 * RoomBoom package is supplied it replaces this folder whole.
 */
final class RoomBoomPresenter
{
    public function openBoomForRoom($room)
    {
        return null;
    }

    public function achievementLevels($ownerId): array
    {
        return [];
    }
}
