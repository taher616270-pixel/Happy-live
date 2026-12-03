<?php

namespace App\Services\Settings;

use App\Services\SettingsService;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 *
 * Kept as its own class rather than folded into SettingsService: that
 * class's docblock explicitly scopes itself OUT of the guarded-key
 * writers ("Deliberately does not touch ... the guarded-key writers
 * gated by Common::withGuardedKeyWrite()"). Guarded-write gating is a different
 * concern from the settings-table cache/read cluster SettingsService owns.
 *
 * $guardedKeyWriteAllowed is read directly (not through a delegate — it is a
 * property, not a method) by App\Classes\AppSetting::set() and
 * App\Models\Setting::booted()'s saving guard; both were updated to point
 * here when this moved.
 */
class SensitiveKeyGuard
{
    /**
     * Sanctioned-write gate for the guarded keys (kill switches a feature declares). The Setting model's
     * saving guard blocks any write of a protected key unless this
     * flag is true, so the ONLY way to persist one of these keys is through the
     * dedicated guarded writers (owner-admin toggles / seed migrations) that
     * wrap their write in withGuardedKeyWrite(). Any generic settings writer
     * (present or future) is blocked automatically without touching it.
     *
     * A per-process static is safe here: PHP handles one request per process at
     * a time with no in-request concurrency on this write path, and even under
     * Octane the finally block below always resets the flag before the call
     * returns or throws, so it never leaks across requests.
     */
    public static bool $guardedKeyWriteAllowed = false;

    /**
     * Keys the base itself guards: the SMTP server the account emails go through (whoever can rewrite these decides where every reset
     * code is delivered) and the push service account. They are not for the generic settings saver: their only writers validate the
     * value and store secrets encrypted (App\Services\Mail\AccountMailSettings, the notification settings card).
     */
    private const BASE_PROTECTED_KEYS = [
        'firebase_service_account_json',
        'mail_driver',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password_enc',
        'smtp_encryption',
        'mail_from_address',
        'mail_from_name',
        // the retired week (#1314) and the two marks the freeze commands write: whoever could write a mark could let the setting go before the week was frozen,
        // and whoever could write week_start would bring a second week back. Only the freeze commands and the retiring write them, inside withGuardedKeyWrite().
        'week_start',
        'week_end',
        'week_freeze_done_at.ranking',
        'week_freeze_done_at.salary',
    ];

    /** @var array<string, list<string>> owner => keys a feature asked to be write-protected */
    private static array $protected = [];

    /** @var array<string, list<string>> owner => keys whose cache slot must not be shared with the bare namespace */
    private static array $spoofSensitive = [];

    /** Empties what the providers declared (the base's own keys stay, they are a constant): for a test that ends, so the next one starts with its own providers' declarations. */
    public static function flush(): void
    {
        if (app()->environment('production')) {
            throw new \LogicException('The flush of SensitiveKeyGuard empties the protected keys: it is for tests only and refuses to run in production');
        }
        self::$protected = [];
        self::$spoofSensitive = [];
        self::$guardedKeyWriteAllowed = false;
    }

    /**
     * A feature declares the settings keys that have a guarded writer of their own (a kill switch, a mode switch). The generic
     * settings savers strip them from their payloads, and the Setting model refuses to write them outside withGuardedKeyWrite().
     * Call it from the provider's register(): reads of a key may come before any provider boots.
     *
     * @param  list<string>  $keys
     */
    public static function protect(string $owner, array $keys): void
    {
        self::$protected[$owner] = array_values(array_unique(array_map('strtolower', $keys)));
    }

    /**
     * Keys anyone may write through the ordinary settings pages, but that must never be read out of the shared cache namespace
     * (a value primed by hand would otherwise answer for a row that does not exist).
     *
     * @param  list<string>  $keys
     */
    public static function spoofSensitive(string $owner, array $keys): void
    {
        self::$spoofSensitive[$owner] = array_values(array_unique(array_map('strtolower', $keys)));
    }

    /** @return list<string> every protected key: the base's own plus what the installed features declared */
    public static function protectedKeys(): array
    {
        return array_values(array_unique(array_merge(self::BASE_PROTECTED_KEYS, ...array_values(self::$protected))));
    }

    /** @return list<string> */
    public static function spoofSensitiveKeys(): array
    {
        return array_values(array_unique(array_merge([], ...array_values(self::$spoofSensitive))));
    }

    public static function isProtected(string $key): bool
    {
        return in_array(strtolower($key), self::protectedKeys(), true);
    }


    public static function withGuardedKeyWrite(callable $cb)
    {
        $prev = self::$guardedKeyWriteAllowed;
        self::$guardedKeyWriteAllowed = true;
        try {
            return $cb();
        } finally {
            self::$guardedKeyWriteAllowed = $prev;
        }
    }

    /**
     * Emergency kill switches (the stop_* / close_* settings keys
     * the owning features register).
     *
     * Reads BOTH stores because the writers are split: the admin
     * toggle writes the settings DB table (UserController) while
     * the other toggles write storage/app/settings.json. Engaged if EITHER
     * store says '1'.
     *
     * FAIL-CLOSED: a key missing from both stores reads as ENGAGED. A store
     * that loses these keys must not turn every switch into a no-op (fail-open): for switches that gate a flow
     * the unknown state must stop the flow, never open it. Keys are seeded, so this default only trips if the stores are lost.
     */
    public static function stopSwitch(string $key): bool
    {
        $db = SettingsService::getSettingValue($key);
        $json = settings()->get($key);

        if ($db === null && $json === null) {
            return true;
        }

        return (string) $db === '1' || (string) $json === '1';
    }
}
