<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

/**
 * PORT (voice rooms -> the room-PK add-on): what a room asks of the PK that may be running in it. The rooms never name the
 * add-on: they ask this port. The add-on binds the real one; without it the rooms get NullRoomPks (no PK anywhere, nothing to sync).
 */
interface RoomPks
{
    /** status of the room's latest PK while it is still running, else 0 (the "is_pk" of every room card) */
    public function runningStatus(int $roomId): int;

    /**
     * runningStatus of many rooms in one read (a banner page asks for all its rooms at once)
     *
     * @param  list<int>  $roomIds
     * @return array<int, int> room id => status (0 when no PK runs there)
     */
    public function runningStatuses(array $roomIds): array;

    /** @return array{pk: object, is_pk: int} the PK block of the enter-room payload ("pk" is an empty object when none runs) */
    public function enterPayload(int $roomId): array;

    /** the running PK mirrors the room's seat string (its teams are read from it) */
    public function syncMics(int $roomId, mixed $mics): void;

    /**
     * Hands a gift's score to the PK running in the room (queued). $idempotencyKey is fixed by the caller once per gift event, so a
     * queue redelivery of the same job scores it once.
     *
     * @param  list<int|string>  $receivedIds
     */
    public function dispatchScore(int $userId, int $roomId, array $receivedIds, float $totalPrice, object $room, string $idempotencyKey): void;

    /** every PK still running in the room is closed (the room went offline) */
    public function endRunning(int $roomId): void;
}
