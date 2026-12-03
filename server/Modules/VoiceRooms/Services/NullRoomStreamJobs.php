<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Contracts\RoomStreamJobs;

/** no room-PK add-on: nothing rides the pipe, so there is nothing to work or send */
final class NullRoomStreamJobs implements RoomStreamJobs
{
    public function setType(mixed $type): static
    {
        return $this;
    }

    public function work(object $roomJob): array
    {
        return [];
    }

    public function sendToStream(array $data): void {}
}
