<?php

namespace Modules\VoiceRooms\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The background a room shows when it has none of its own: what the backgrounds feature answers for `default_room_background`
 * (null when none is set, or when that feature is not installed). One reader and one cache for the room list, my rooms, the user's
 * rooms, the entrance and the me answer: they used to ask a name nobody registered any more (store.default_background), so the
 * answer was always null and a room without its own background showed none.
 */
final class DefaultRoomBackground
{
    public const CACHE_KEY = 'rooms:default_background';
    public const CONFIG_NAME = 'default_room_background';
    private const TTL = 300;

    public static function get(): ?string
    {
        // '' stands for "no default" so that the answer is cached too (Cache::remember never stores null)
        $value = Cache::remember(self::CACHE_KEY, self::TTL, fn (): string => (string) (\App\Support\UserPayload::value(null, 'default_room_background', null, null) ?? ''));

        return $value === '' ? null : $value;
    }

    /** the Room model reads `request()->default_background` for a room without a background of its own */
    public static function apply(): void
    {
        request()->default_background = self::get();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('default_background');
    }
}
