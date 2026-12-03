<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * The live broadcast's own settings for the real-time engine (UTD Stream): the engine url, the app id and key, and the two secrets (the
 * one this server presents to the engine, the one the engine signs its webhooks with). They live in the `settings` table under
 * `live.utd_stream.<key>`; the old `configs` rows (`utd_stream_<key>`) were moved here by a migration.
 */
final class LiveStreamSettings
{
    public const KEYS = ['base_url', 'app_id', 'app_key', 'server_secret', 'callback_secret'];

    /** the keys whose value is never sent back to the panel */
    public const SECRETS = ['app_key', 'server_secret', 'callback_secret'];

    /** the broadcast's own send switch of the identity attributes (rooms keep theirs); off unless an admin turned it on */
    public const IDENTITY_SEND = 'identity_attributes_send';

    /** the broadcast page's own switch: the live voice rooms are listed there with the streams (off unless an admin turned it on) */
    public const SHOW_VOICE_ROOMS = 'show_voice_rooms';

    public static function settingKey(string $key): string
    {
        return 'live.utd_stream.' . $key;
    }

    public static function identitySendEnabled(): bool
    {
        return self::get(self::IDENTITY_SEND) === '1';
    }

    public static function setIdentitySend(bool $on): void
    {
        (new SettingsService())->set(self::settingKey(self::IDENTITY_SEND), $on ? '1' : '0');
    }

    public static function showVoiceRooms(): bool
    {
        return self::get(self::SHOW_VOICE_ROOMS) === '1';
    }

    public static function setShowVoiceRooms(bool $on): void
    {
        (new SettingsService())->set(self::settingKey(self::SHOW_VOICE_ROOMS), $on ? '1' : '0');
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

    /** Saves a validated form: a secret left blank keeps the stored one, the url and the app id may be cleared. */
    public static function saveAll(array $data): void
    {
        DB::transaction(function () use ($data) {
            foreach (self::KEYS as $key) {
                $value = trim((string) ($data[$key] ?? ''));
                if ($value !== '' || ! in_array($key, self::SECRETS, true)) {
                    self::set($key, $value);
                }
            }
        });
    }
}
