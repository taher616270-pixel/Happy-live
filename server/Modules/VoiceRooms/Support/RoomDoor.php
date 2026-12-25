<?php

namespace Modules\VoiceRooms\Support;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\Room;

/**
 * Entry to a room locked with a password: {@see refusal()} on entering, {@see isOpenTo()} for the calls that follow.
 */
final class RoomDoor
{
    private const PER_ROOM = 5;
    private const PER_ROOM_SECONDS = 600;
    private const PER_PERSON = 20;
    private const PER_PERSON_SECONDS = 3600;
    private const OF_ROOM = 60;
    private const OF_ROOM_SECONDS = 3600;
    private const ENTRY_SECONDS = 604800;
    /** longer than the app's token renewal */
    private const INSIDE_SECONDS = 7200;

    /** the refusal, or null */
    public static function refusal(Room $room, User $user, mixed $typed): ?JsonResponse
    {
        if (! self::guards($room, $user)) {
            return null;
        }
        if (! $typed) {
            return Common::apiResponse(false, __('The room is locked, please enter the password'), null, 409);
        }
        if ($wait = self::reserveTry((int) $user->id, (int) $room->id)) {
            return Common::apiResponse(false, __('Too many wrong passwords. Please try again later (minutes left: :minutes).', ['minutes' => (int) ceil($wait / 60)]), null, 429)
                ->header('Retry-After', (string) $wait);
        }
        if (! is_scalar($typed) || ! hash_equals((string) $room->room_pass, (string) $typed)) {
            return Common::apiResponse(false, __('Password is incorrect, please re-enter'), null, 410);
        }
        self::giveBackTry((int) $user->id, (int) $room->id);

        return null;
    }

    /** called on every entry */
    public static function entered(Room $room, int $userId): void
    {
        if ((int) $room->uid !== $userId) {
            Cache::put(self::entryKey((int) $room->id, $userId), self::mark($room), self::ENTRY_SECONDS);
            Cache::put(self::insideKey((int) $room->id, $userId), 1, self::INSIDE_SECONDS);
        }
    }

    /** called on leaving */
    public static function left(int $roomId, int $userId): void
    {
        Cache::forget(self::insideKey($roomId, $userId));
    }

    /** called on a kick */
    public static function putOut(int $roomId, int $userId): void
    {
        Cache::forget(self::entryKey($roomId, $userId));
        Cache::forget(self::insideKey($roomId, $userId));
    }

    public static function isOpenTo(Room $room, User $user): bool
    {
        if ((int) $room->uid === (int) $user->id) {
            return true;
        }
        $entry = Cache::get(self::entryKey((int) $room->id, (int) $user->id));
        if (is_string($entry)) {
            $insideKey = self::insideKey((int) $room->id, (int) $user->id);
            $inside = Cache::has($insideKey);
            if ($inside) {
                Cache::touch($insideKey, self::INSIDE_SECONDS);
            }
            if ($inside || hash_equals(self::mark($room), $entry)) {
                return true;
            }
        }

        return ! $room->room_pass || ((int) User::query()->whereKey($user->id)->value('now_room_uid') === (int) $room->id
            && EnteredRoom::query()->where('uid', $user->id)->where('rid', $room->id)->exists());
    }

    private static function guards(Room $room, User $user): bool
    {
        return $room->room_pass && (int) $room->uid !== (int) $user->id;
    }

    private static function entryKey(int $roomId, int $userId): string
    {
        return "voice_rooms:door:{$roomId}:{$userId}";
    }

    private static function insideKey(int $roomId, int $userId): string
    {
        return "voice_rooms:inside:{$roomId}:{$userId}";
    }

    private static function mark(Room $room): string
    {
        return hash_hmac('sha256', $room->id . '|' . $room->room_pass, (string) config('app.key'));
    }

    /** @return int seconds to wait, 0 when there is no wait */
    private static function reserveTry(int $userId, int $roomId): int
    {
        [$atRoom, $ofPerson, $ofRoom] = self::counters($userId, $roomId);
        $tries = RateLimiter::hit($atRoom, self::PER_ROOM_SECONDS);
        $all = RateLimiter::hit($ofPerson, self::PER_PERSON_SECONDS);
        $everybody = RateLimiter::hit($ofRoom, self::OF_ROOM_SECONDS);

        $overRoom = $tries > ($everybody > self::OF_ROOM ? 1 : self::PER_ROOM);
        $overPerson = $all > self::PER_PERSON;
        if (! $overRoom && ! $overPerson) {
            return 0;
        }
        $wait = max($overRoom ? RateLimiter::availableIn($atRoom) : 0, $overPerson ? RateLimiter::availableIn($ofPerson) : 0);
        self::giveBackTry($userId, $roomId);

        return max(1, $wait);
    }

    private static function giveBackTry(int $userId, int $roomId): void
    {
        [$atRoom, $ofPerson, $ofRoom] = self::counters($userId, $roomId);
        RateLimiter::decrement($atRoom, self::PER_ROOM_SECONDS);
        RateLimiter::decrement($ofPerson, self::PER_PERSON_SECONDS);
        RateLimiter::decrement($ofRoom, self::OF_ROOM_SECONDS);
    }

    /** @return array{string, string, string} */
    private static function counters(int $userId, int $roomId): array
    {
        return ["voice_rooms:pass:{$userId}:{$roomId}", "voice_rooms:pass:{$userId}", "voice_rooms:pass:room:{$roomId}"];
    }
}
