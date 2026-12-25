<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\VoiceRooms\Contracts\RoomSeats;
use Modules\VoiceRooms\Contracts\StreamEngine;
use Modules\VoiceRooms\Entities\Room;

/**
 * The seats of a room from the real-time kit, read once per room object (a scoring and the observer that saves the teams read the same snapshot);
 * the rooms' own `rooms.microphone` column answers when the engine is not there or its answer cannot be read (measured: a PK with 13 gifts to a
 * seated receiver stayed 0/0 when only the column was read).
 */
final class KitRoomSeats implements RoomSeats
{
    /** A good answer of the kit is kept for a few seconds, so the sends of one room (a lucky gift asks for the seats on every send) do not each wait on the kit. */
    private const KEEP_SECONDS = 3;

    /** What is kept when the kit did not answer (it is not asked again for the same seconds: a down kit is one wait, not one per send). */
    private const DID_NOT_ANSWER = 'did_not_answer';

    public function occupants(Room $room): array
    {
        return $this->read($room)['occupants'];
    }

    public function occupantAt(Room $room, int $position): ?int
    {
        return $this->read($room)['occupants'][$position] ?? null;
    }

    public function isLocked(Room $room, int $position): bool
    {
        return in_array($position, $this->read($room)['locked'], true);
    }

    /** @return array{occupants: array<int,int>, locked: list<int>} one read of the kit per room object */
    private function read(Room $room): array
    {
        static $seen = null;
        $seen ??= new \WeakMap();
        if (isset($seen[$room])) {
            return $seen[$room];
        }
        $engine = $this->fromEngine($room);

        return $seen[$room] = $engine ?? ['occupants' => $this->fromColumn($room->getRawOriginal('microphone')), 'locked' => []];
    }

    public function snapshot(Room $room): ?string
    {
        // getRawOriginal(), not the `microphone` property: Room::getMicrophoneAttribute() shadows the raw column with the (always-empty) room_microphones relation
        $raw = $room->getRawOriginal('microphone');

        return $raw === null ? null : (string) $raw;
    }

    /** @return array{occupants: array<int,int>, locked: list<int>}|null null when the engine is not there or its answer cannot be read */
    private function fromEngine(Room $room): ?array
    {
        $key = 'voice_rooms.room_seats.' . $room->id;
        $kept = Cache::get($key);
        if ($kept === self::DID_NOT_ANSWER) {
            return null;
        }
        if (is_array($kept)) {
            return $kept;
        }
        try {
            $response = app(StreamEngine::class)->getRoomSeats((string) $room->id);
        } catch (\Throwable $e) {
            Log::warning('room seats: the kit did not answer, the rooms column answers', ['room_id' => $room->id, 'reason' => $e::class . ': ' . $e->getMessage()]);
            Cache::put($key, self::DID_NOT_ANSWER, self::KEEP_SECONDS);

            return null;
        }
        $rows = is_array($response) ? ($response['seats'] ?? null) : null;
        if (! is_array($rows)) {
            Log::warning('room seats: the kit answer has no seats, the rooms column answers', ['room_id' => $room->id, 'reason' => 'unreadable answer']);
            Cache::put($key, self::DID_NOT_ANSWER, self::KEEP_SECONDS);

            return null;
        }
        $occupants = [];
        $locked = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $position = $row['seat_index'] ?? $row['index'] ?? null;
            if (is_numeric($position) && ($row['locked'] ?? false) === true) {
                $locked[] = (int) $position;
            }
            $identity = $row['occupant_identity'] ?? $row['identity'] ?? null;
            if (! is_numeric($position) || ! is_numeric($identity) || (int) $identity <= 0) {
                continue;
            }
            $occupants[(int) $position] = (int) $identity;
        }

        Cache::put($key, ['occupants' => $occupants, 'locked' => $locked], self::KEEP_SECONDS);

        return ['occupants' => $occupants, 'locked' => $locked];
    }

    /**
     * The column: comma-separated, the index is the seat position (0 is the owner's seat), each element "userId#status" or a bare value.
     * "0" and "0#1" are an empty seat (a status with no occupant), not occupant zero.
     *
     * @return array<int,int>
     */
    private function fromColumn(?string $micString): array
    {
        if ($micString === null || trim($micString) === '') {
            return [];
        }
        $occupied = [];
        foreach (explode(',', $micString) as $position => $element) {
            $element = trim($element);
            if ($element === '') {
                continue;
            }
            $userId = str_contains($element, '#') ? explode('#', $element, 2)[0] : $element;
            if (! is_numeric($userId) || (int) $userId <= 0) {
                continue;
            }
            $occupied[(int) $position] = (int) $userId;
        }

        return $occupied;
    }
}
