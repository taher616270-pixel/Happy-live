<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Services\SettingsService;

/**
 * The voice rooms' own settings for the real-time engine (UTD Stream): the engine url, the app id and key, and the two secrets (the one this
 * server presents to the engine, the one the engine signs its webhooks with). They live in the `settings` table under
 * `voice_rooms.utd_stream.<key>`;  The old `configs` rows (`utd_stream_<key>`) were moved here by a migration.
 */
final class StreamSettings
{
    public const KEYS = ['base_url', 'app_id', 'app_key', 'server_secret', 'callback_secret'];

    /** the keys whose value is never sent back to the panel */
    public const SECRETS = ['app_key', 'server_secret', 'callback_secret'];

    public static function settingKey(string $key): string
    {
        return 'voice_rooms.utd_stream.' . $key;
    }

    public static function get(string $key): ?string
    {
        $value = SettingsService::getSettingValue(self::settingKey($key));

        return ($value === null || $value === '') ? null : (string) $value;
    }

    public static function set(string $key, string $value): void
    {
        // only the five keys of this screen, under this feature's own prefix: never a key a request could pick
        if (! in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException('not a setting of this screen: ' . $key);
        }

        (new SettingsService())->set(self::settingKey($key), $value);
    }
}
