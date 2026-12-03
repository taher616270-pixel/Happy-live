<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

/**
 * PORT (voice rooms -> the room-PK add-on): the worker of the Redis pipe the rooms' stream command drains (the PK score frames the gift
 * side collected). The command never names the add-on: it asks this port, and without the add-on (NullRoomStreamJobs) every item is a no-op.
 */
interface RoomStreamJobs
{
    /** picks the worker of a job type; a type nobody serves is ignored */
    public function setType(mixed $type): static;

    /** @return array<string, mixed> the part of one item that goes to the stream */
    public function work(object $roomJob): array;

    /** @param array<string, mixed> $data everything collected for the type in one pass */
    public function sendToStream(array $data): void;
}
