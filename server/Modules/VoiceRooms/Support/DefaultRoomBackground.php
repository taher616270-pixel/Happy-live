<?php

namespace Modules\VoiceRooms\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The background a room shows when it has none of its own (the rooms have a default background of their own, with no store and
 * no add-on): the picture the admin set in the rooms' settings (`default_room_background`, the Room background tab), else the one that ships with the
 * rooms ({@see SHIPPED}). It is never null, so a room opens with a picture on a fresh install. One reader and one cache for the room list, my rooms, the
 * user's rooms, the entrance, the me answer and the app-check.
 *
 * The stored value is the path the admin's upload (or the add-on that held this setting before) wrote: the app resolves it against the media address;
 * the shipped picture is answered as a full address (the media disk does not hold it).
 */
final class DefaultRoomBackground
{
    public const CACHE_KEY = 'rooms:default_background';
    public const CONFIG_NAME = 'default_room_background';

    /** the picture that ships with the rooms (Resources/public/images/room-defaults, published to public/images) */
    public const SHIPPED = 'images/room-defaults/background.webp';
    private const TTL = 300;

    /** what the admin set, or null (a row with a blank value is none) */
    public static function stored(): ?string
    {
        $value = \App\Helpers\Common::getConfig(self::CONFIG_NAME);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public static function shipped(): string
    {
        return asset(self::SHIPPED);
    }

    public static function get(): string
    {
        // only what the admin set is cached ('' = none): the full address of the shipped picture comes from the request's own origin (asset()), so it
        // is built at each read and never kept for the others
        $stored = Cache::remember(self::CACHE_KEY, self::TTL, fn (): string => self::stored() ?? '');

        return $stored === '' ? self::shipped() : $stored;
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
