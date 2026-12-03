<?php

namespace App\Support;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Whether a device id names one device.
 *
 * When the app cannot read the device id it still sends a marker in its place
 * (app/lib/src/core/network/dio_factory.dart `_deviceIdMarkers`, and
 * core/utils/methods.dart), and login stores that marker as users.device_token.
 * Every phone that failed the same way sends the same string, so a device ban
 * or a device match on it reaches every one of those accounts.
 */
final class DeviceIds
{
    /** Lower case: MySQL compares device_number without case. */
    public const PLACEHOLDERS = [
        'failed_to_get_deviceid',
        'null_device_id',
    ];

    /** The engine's own cap; an id past it was never a real ANDROID_ID. */
    public const MAX_LENGTH = 200;

    /** Panel key. Absent means ON - see registrationRequiresRealDeviceId(). */
    public const REGISTER_GUARD_SETTING = 'require_real_device_id_on_register';

    /** Panel key: accounts one device may create. Per install, white label. */
    public const LIMIT_SETTING = 'register_account';

    /** Used when LIMIT_SETTING is absent, blank or unusable. */
    public const DEFAULT_ACCOUNTS_PER_DEVICE = 3;

    public static function isReal(?string $deviceId): bool
    {
        $id = strtolower(trim((string) $deviceId));

        return $id !== '' && !in_array($id, self::PLACEHOLDERS, true);
    }

    /**
     * Safe to write to a log line: the last 4 characters only, enough to
     * correlate log entries without reproducing a value an attacker could
     * replay to poison another user's device ban or account limit.
     */
    public static function redact(?string $deviceId): ?string
    {
        $id = (string) $deviceId;

        if ($id === '') {
            return $deviceId === null ? null : '';
        }

        return '...' . mb_substr($id, -4);
    }

    /**
     * The device this request came from, or null when it did not name one.
     *
     * THE HEADER, NEVER THE BODY. The app sets X-Device-Token in an
     * unconditional Dio interceptor (dio_factory.dart), so it is present on
     * every call including the unauthenticated login and register - the body
     * copy adds nothing except a second, forgeable answer to the same
     * question. Reading the body here is what let a caller omit the field to
     * skip the accounts-per-device limit, or invent a fresh value to get a
     * private empty device for every new account.
     *
     * A marker is not a device. Every handset that fails to read its
     * ANDROID_ID sends the same string, so counting it would make all of them
     * one device and lock the fourth stranger out of his own phone. null is
     * the honest answer: "this request did not tell us which device it is".
     */
    public static function fromRequest(Request $request): ?string
    {
        $id = trim((string) $request->header('X-Device-Token'));

        if (!self::isReal($id) || mb_strlen($id) > self::MAX_LENGTH) {
            return null;
        }

        return $id;
    }

    /** X-Device-Model: brand and model as the phone names itself ("Samsung SM-A175F"); null when absent or blank. */
    public static function modelFromRequest(Request $request): ?string
    {
        return self::label($request->header('X-Device-Model'), 120);
    }

    /** X-OS-Version: the system and its version ("Android 15", "iOS 18.1"); null when absent or blank. */
    public static function osVersionFromRequest(Request $request): ?string
    {
        return self::label($request->header('X-OS-Version'), 40);
    }

    private static function label(mixed $value, int $max): ?string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_array($value) ? '' : (string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /**
     * How many accounts one device may CREATE on this install.
     *
     * White label: the owner of each install decides this. One project wants
     * three, another wants one, another wants a hundred - so it is a panel
     * setting (settings.register_account), never a constant in the code.
     *
     * Deliberately not `(int) ($value ?? 3)`. That idiom reads a blank saved
     * from the panel as 0, and a limit of 0 does not mean "no accounts per
     * device", it means NOBODY ON THIS INSTALL CAN EVER REGISTER AGAIN - the
     * loudest possible failure, arrived at in silence. Absent and blank both
     * mean the documented default; anything unusable says so and falls back
     * rather than locking the install.
     */
    public static function accountsPerDeviceLimit(): int
    {
        $raw = Common::getSettingValue(self::LIMIT_SETTING);

        if ($raw === null || trim((string) $raw) === '') {
            return self::DEFAULT_ACCOUNTS_PER_DEVICE;
        }

        $trimmed = trim((string) $raw);

        // ctype_digit, not is_numeric: '3.7', '1e3' and '-1' are all things a
        // panel field can hold and none of them is a count of accounts.
        if (!ctype_digit($trimmed) || (int) $trimmed < 1) {
            Log::error('Unusable value for ' . self::LIMIT_SETTING . ', using the default', [
                'value' => $trimmed,
                'default' => self::DEFAULT_ACCOUNTS_PER_DEVICE,
            ]);

            return self::DEFAULT_ACCOUNTS_PER_DEVICE;
        }

        return (int) $trimmed;
    }

    /**
     * Whether creating a NEW account requires a device we can actually name.
     *
     * ON by default, and deliberately not expressed as `(int) ($value ?? 1)`:
     * that idiom reads a blank saved from the panel as 0 and turns the guard
     * off without anyone asking it to. Here ABSENT and BLANK both mean ON, so
     * an install that never opened the page behaves exactly like a fresh one,
     * and only an explicit, recognised "off" switches it off.
     *
     * The switch exists because the risk is zero today - not zero
     * tomorrow. If a new handset model starts failing to read its id we would
     * be refusing real signups, and this has to be turnable off from the panel
     * in a minute instead of a deploy cycle.
     */
    public static function registrationRequiresRealDeviceId(): bool
    {
        $raw = Common::getSettingValue(self::REGISTER_GUARD_SETTING);

        if ($raw === null || trim((string) $raw) === '') {
            return true;
        }

        $normalized = strtolower(trim((string) $raw));

        if (in_array($normalized, ['0', 'false', 'off', 'no'], true)) {
            return false;
        }

        if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }

        // An unreadable value is not permission to stop guarding. Saying so is
        // the difference between a guard that was switched off and one that
        // quietly stopped working.
        Log::error('Unreadable value for ' . self::REGISTER_GUARD_SETTING . ', guard stays ON', [
            'value' => $normalized,
        ]);

        return true;
    }
}
