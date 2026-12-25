<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Domain\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Contracts\StreamEngine;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Repositories\RoomVisitorRepository;
use Modules\VoiceRooms\Services\MicDayTimer;
use Modules\VoiceRooms\Services\RoomHands;

/**
 * Putting a person out of a room: a KICK (طرد) takes him out at once and he cannot come back for N minutes (N goes
 * to the engine with the order); a BAN (حظر) takes him out at once and he cannot come back until somebody lifts it.
 *
 * Both are the engine's room-scoped ban (POST /rooms/ban, with `duration` for a kick). The engine's "remove participant" is not a kick:
 * the person walks back in at once, so it is only the fallback when the ban could not be delivered (our own token mint still refuses a
 * blacklisted user, so he cannot get a new engine token meanwhile).
 */
final class RoomExpulsion
{
    /** The minutes of a kick that comes without a number. */
    public const DEFAULT_KICK_MINUTES = 5;

    /** The longest kick: the last choice of the kick dialog (24 hours). A bigger number is cut to it, never turned into a ban. */
    public const MAX_KICK_MINUTES = 1440;

    public static function kickMinutes(mixed $requested): int
    {
        $minutes = (int) $requested;

        return $minutes > 0 ? min($minutes, self::MAX_KICK_MINUTES) : self::DEFAULT_KICK_MINUTES;
    }

    /**
     * @param  int|null  $seconds  how long he stays out; null = until somebody lifts the ban
     * @param  bool  $banInEngine  false when a longer ban of him already stands in the engine and must not be shortened
     */
    public function expel(Room $room, int $userId, ?int $seconds, bool $banInEngine = true): void
    {
        RoomHands::quitHand2($room->uid, $userId);
        // quitHand2 computes the new visitor list but does not persist the removal.
        try {
            app(RoomVisitorRepository::class)->removeVisitor($room->id, $userId);
        } catch (\Throwable $e) {
            Log::warning('expel: removing the visitor failed', ['room_id' => $room->id, 'user_id' => $userId, 'error' => $e->getMessage()]);
        }

        if ($banInEngine) {
            $this->engine($room, $userId, $seconds);
        } else {
            // the longer ban already stands in the engine; he is still taken out of the room now
            $this->removeParticipant($room, $userId);
        }

        User::whereKey($userId)->update(['now_room_uid' => 0]);
        \Modules\VoiceRooms\Support\RoomDoor::putOut((int) $room->id, $userId);

        RoomData::sendToStream_4('SendCustomCommand', $room->id, $room->uid, $userId, json_encode([
            'messageContent' => [
                'message' => 'kickout',
                'type' => $seconds === null ? 'ban' : 'kick',
                // only the person put out acts on this frame
                'user_id' => $userId,
                'duration' => $seconds === null ? 0 : (int) ceil($seconds / 60),
            ],
        ]));

        MicDayTimer::calcTime($userId);
    }

    /**
     * Lifts the engine side of a ban (the room's own list is the repository's).
     *
     * @return bool false when the engine did not take it (a 404 = it had no such ban = lifted)
     */
    public function lift(Room $room, int $userId): bool
    {
        try {
            $outcome = null;
            app(StreamEngine::class)->unbanUser((string) $userId, (string) $room->id, $outcome);
            if (! ($outcome['delivered'] ?? false) && ($outcome['status'] ?? null) !== 404) {
                Log::warning('expel: engine unban not delivered', ['room_id' => $room->id, 'user_id' => $userId, 'outcome' => $outcome]);

                return false;
            }
        } catch (\Throwable $e) {
            Log::warning('expel: engine unban failed', ['room_id' => $room->id, 'user_id' => $userId, 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }

    private function engine(Room $room, int $userId, ?int $seconds): void
    {
        $engine = app(StreamEngine::class);
        $delivered = false;
        try {
            $outcome = null;
            $engine->banUser((string) $userId, (string) $room->id, null, $seconds, $outcome);
            $delivered = (bool) ($outcome['delivered'] ?? false);
        } catch (\Throwable $e) {
            Log::warning('expel: engine ban failed', ['room_id' => $room->id, 'user_id' => $userId, 'error' => $e->getMessage()]);
        }

        if (! $delivered) {
            // He is out now at least; the token mint refuses him for as long as the room's list says.
            $this->removeParticipant($room, $userId);
        }
    }

    private function removeParticipant(Room $room, int $userId): void
    {
        try {
            app(StreamEngine::class)->kickUser((string) $room->id, (string) $userId);
        } catch (\Throwable $e) {
            Log::warning('expel: engine kick failed', ['room_id' => $room->id, 'user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }
}
