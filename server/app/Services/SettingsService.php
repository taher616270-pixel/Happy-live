<?php

namespace App\Services;

use App\Helpers\Common;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * One name for the two things every settings-table (`settings`) writer was
 * doing by hand: persist the row, then keep its cache slot in step.
 *
 * Callers no longer re-write `Setting::updateOrCreate(...); Cache::forget($key);
 * Cache::put($key, $value[, $ttl]);` inline.
 *
 * This does NOT replace `SettingObserver`, which still runs on every
 * `Setting::save()` regardless of caller and owns the aggregate invalidation
 * (`all_settings`, theme keys, white-label keys, app-sync timestamps). It only
 * replaces the per-key forget-then-prime boilerplate callers rolled by hand on
 * top of that.
 *
 * the `settings`-table
 * read/cache-key cluster moved here verbatim from `App\Helpers\Common`
 * ; `Common`'s own methods are now one-line
 * delegators to the statics below. `all()` still delegates to
 * `VersionController`'s aggregate cache rather than duplicating it.
 *
 * Deliberately does not touch `settings.json` (App\Classes\AppSetting /
 * `settings()`), the protected-key writers gated by
 * `Common::withGuardedKeyWrite()` (still `Common`'s own — the protected-key set
 * is referenced from here, not duplicated), or the `configs` table
 * (`Common::getConf`/`all_configs`) — three different, already-governed
 * stores.
 */
class SettingsService
{
    /**
     * Cached read of one key from the `settings` table.
     */
    public function get(string $key, $default = null)
    {
        return self::getSettingValue($key) ?? $default;
    }

    /**
     * Persist one key. Cache invalidation is `SettingObserver`'s job alone
     * (a product decision): `Setting::updateOrCreate()` fires `saved()`,
     * which forgets both this key's cache slot (`Common::forgetSettingCaches()`
     * — the bare key AND the namespaced `settingCacheKey()` for protected
     * keys, so a the protected or spoof-sensitive sets key is
     * covered the same as an ordinary one) and the aggregate keys
     * (`all_settings`, theme keys, white-label keys).
     *
     * Until this fix, `set()` ALSO forgot-then-re-primed the cache slot by
     * hand with `Cache::put($cacheKey, $value, $ttl)` — a second copy of what
     * the observer already does, and a `Cache::put()` with no `$ttl` stores
     * the value with the cache store's default/no expiration, which is
     * exactly the "manual Cache::put plants a year-old value" risk of a stale value planted by hand. Forgetting (not priming) is correct: the
     * next read recomputes via `Cache::rememberForever()` in
     * `getSettingValue()` below, one extra query, never a stale value.
     *
     * $ttl is kept in the signature only so existing call sites do not need
     * touching; it is no longer read.
     *
     * @param  \DateTimeInterface|\DateInterval|int|null  $ttl
     */
    public function set(string $key, $value, $ttl = null): void
    {
        \App\Support\SettingsGuard::assertWritableKey($key);
        // every decision below is taken on the key as the row stores it (STOP_SOMETHING is stop_something)
        $key = \App\Support\SettingsGuard::storedKey($key);

        // A blank/untouched secret box means "unchanged", never "wipe".
        if (\App\Support\SettingsGuard::keepsStoredOnBlank($key, $value)) {
            return;
        }

        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * The aggregate the mobile app-check endpoint serves, keyed by the same
     * cache VersionController::getSettingsArray() reads
     * (`all_settings` -> CacheHelper::cacheSettings()).
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $settings = Cache::get('all_settings') ?: \App\Helpers\CacheHelper::cacheSettings();

        return $settings ? $settings->pluck('value', 'key')->toArray() : [];
    }

    /**
     * Per-process memo for the cold-boot table probe below. Schema::hasTable()
     * is an INFORMATION_SCHEMA read over the WHOLE schema (400+ tables here),
     * measured at 11-13 ms per call — and it was being paid on every settings
     * lookup whose value is null, because rememberForever() cannot cache a null
     * and therefore re-runs the closure every single time.
     *
     * One item send does five such lookups (one flag once, one more key
     * four times from the bucket keys), so an install whose rows
     * for those keys were never written paid ~60 ms of INFORMATION_SCHEMA per
     * item.
     *
     * A table cannot appear and vanish inside one process, so the probe is
     * asked once and remembered. `false` is not memoised: that is the
     * pre-migration state, and it has to be allowed to become true.
     */
    private static ?bool $settingsTableExists = null;

    /**
     * The cache slot a key's value is memoised in.
     *
     * A PROTECTED key is namespaced, an ordinary one keeps the bare name it has
     * always used. The bare namespace is shared with everything else this app
     * caches, and several writers prime a setting there by hand, so anything
     * able to put one value in the cache could decide what a protected switch says
     * with no row behind it: Cache::forever('some_switch', 'unit') made
     * the switch's current() answer 'unit' against an empty settings table
     * SettingObserver already forgets BOTH
     * names on every save, so the namespaced slot is invalidated exactly as the
     * bare one is.
     *
     * Scoped to the protected keys on purpose. Namespacing every key would
     * silently drop the cache prime that dozens of call sites (and tests) do by
     * hand for ordinary keys - they would still be correct, by falling through
     * to the row, but a settings key with no row and only a cached value would
     * change meaning. The keys where a spoof matters are the ones that
     * need the separate namespace.
     */
    public static function settingCacheKey(string $key): string
    {
        $normalized = mb_strtolower(trim($key));

        return in_array($normalized, \App\Services\Settings\SensitiveKeyGuard::protectedKeys(), true)
            || in_array($normalized, \App\Services\Settings\SensitiveKeyGuard::spoofSensitiveKeys(), true)
            ? 'settings.' . $key
            : $key;
    }

    /**
     * Drop BOTH cache slots a setting can live in.
     *
     * A key that moves into the namespaced slot keeps its bare one for as long
     * as some writer still primes it by hand, so forgetting one name is how a
     * stale answer survives a write. SettingObserver already does this for
     * every model save; this is for the callers that write the row directly
     * (a migration, a console fix, a test fixture) and therefore never reach
     * the observer at all.
     */
    public static function forgetSettingCaches(string $key): void
    {
        Cache::forget($key);
        Cache::forget(self::settingCacheKey($key));
        Cache::forget($key . self::ABSENT_SUFFIX);
        Cache::forget(self::settingCacheKey($key) . self::ABSENT_SUFFIX);
    }

    /** Whether $key may only be written by its own guarded writer. */
    public static function isProtectedSettingKey(string $key): bool
    {
        return ! \App\Support\SettingsGuard::isValidKey($key) || in_array(strtolower($key), \App\Services\Settings\SensitiveKeyGuard::protectedKeys(), true);
    }

    /**
     * A generic key/value settings payload with every protected key taken out,
     * and the names of the ones removed.
     *
     * The panel has five savers that persist whatever keys the request names,
     * each gated by one ordinary slug: SettingsController::update and
     * ::updateAppConfig, the feature settings controllers,
     * and the feature settings controllers' save methods. The Setting model
     * refuses a protected key outright, which is the guarantee - but a refusal
     * mid-loop is an exception the operator reads as a crash, after the keys
     * before it in the payload were already written. So the savers take them
     * out first and say so.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $stripped  out: the keys removed, for the message.
     *         Untyped on purpose - a caller passing a variable it has not
     *         declared (the normal way to read an out parameter) hands PHP a
     *         null, which an `array` hint rejects with a TypeError, i.e. the
     *         500 this whole guard exists to avoid.
     * @return array<string, mixed>
     */
    public static function withoutProtectedSettingKeys(array $data, &$stripped = []): array
    {
        $stripped = [];

        foreach (array_keys($data) as $key) {
            // the six colours are saved by Settings > App colors alone (PanelColors::save judges them; a named theme may lock them)
            if (self::isProtectedSettingKey((string) $key) || \App\Support\PanelColors::isColorKey((string) $key)) {
                $stripped[] = (string) $key;
                unset($data[$key]);
            }
        }

        return $data;
    }

    /**
     * Suffix for the short-lived "this key has no row" marker — see the
     * ABSENT_TTL_SECONDS docblock below for why it exists and why it is a TTL,
     * not `Cache::forever()`.
     */
    private const ABSENT_SUFFIX = ':absent';

    /**
     * How long an unset key's absence is remembered before the next read
     * checks the row again.
     *
     * `Cache::rememberForever()` cannot
     * cache a `null` result (`Illuminate\Cache\Repository::get()` treats any
     * stored `null` exactly like a cache miss, for every store, including
     * Octane's Swoole-table store — there is no way to tell "cached null" from
     * "never cached" apart once it round-trips through `Repository::get()`).
     * So a key with no `settings` row never gets stuck at null; it just never
     * gets cached at all, and pays a fresh `SELECT` on every single call,
     * forever. Measured: 5 calls to `getSettingValue()` on an unset key = 5
     * `SELECT ... FROM settings WHERE key = ?` queries, every time, on every
     * request that reads it (an exchange service, a mode service,
     * a feature's service, the settings pages of the features).
     *
     * A short TTL negative cache fixes the query count without the risk a
     * `Cache::forever()` marker would carry: a row written by a path that
     * bypasses `Setting::save()` (a migration, a console fix — see
     * `forgetSettingCaches()` above) would leave a forever-cached "absent"
     * marker stuck behind a value that now exists. 30s bounds that staleness
     * for every caller automatically, on top of `forgetSettingCaches()` above
     * already clearing it immediately for any caller that does know to call
     * it.
     */
    private const ABSENT_TTL_SECONDS = 30;

    public static function getSettingValue($key)
    {
        $key = (string) $key;
        $cacheKey = self::settingCacheKey($key);

        // the cache holds the row as it is stored (an envelope for a secret), never the clear text: Redis is a file on a disk too
        $value = Cache::get($cacheKey);
        if ($value !== null) {
            return \App\Support\Secrets\SecretVault::reveal($key, $value);
        }

        if (Cache::get($cacheKey . self::ABSENT_SUFFIX) === true) {
            return null;
        }

        // Cold-boot safety: before migrations the settings table is absent, so
        // reading it during artisan bootstrap (migrate, package:discover, the
        // console schedule) would throw. Fall back to null until it exists,
        // without caching anything — a table cannot appear and vanish inside
        // one process, so nothing here needs to survive past it.
        try {
            if (self::$settingsTableExists !== true) {
                self::$settingsTableExists = \App\Support\SchemaProbe::hasTable('settings');
            }
            if (! self::$settingsTableExists) {
                return null;
            }

            // the stored text (toBase: no accessor), so what is cached below is the envelope
            $dbValue = Setting::where('key', $key)->toBase()->value('value');
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e, 'settings')) {
                throw $e;
            }

            // The table may be repaired by a later migration; do not cache this miss.
            self::$settingsTableExists = false;
            Cache::forget($cacheKey . self::ABSENT_SUFFIX);

            return null;
        }

        if ($dbValue === null) {
            Cache::put($cacheKey . self::ABSENT_SUFFIX, true, self::ABSENT_TTL_SECONDS);
            return null;
        }

        Cache::forever($cacheKey, $dbValue);
        return \App\Support\Secrets\SecretVault::reveal($key, $dbValue);
    }

    /**
     * The brand name to print on anything a customer or their users can see.
     *
     * Every deployment is white-label, so the name lives in settings where the
     * panel writes it. config('app.name_en') falls back to the literal string
     * "Laravel" when APP_NAME_EN is unset, and that shipped to a customer's
     * public pages — a provider name on a customer's own site. Read settings
     * first, then the env override, and only then anything else.
     */
    public static function brandName(?string $lang = 'en')
    {
        // ONE resolver for the brand on anything a customer can see (the pushes, the pages, the mail): the panel
        // title, else the deploy's own env name, else '' - never the framework's "Laravel". The language defaults to English.
        return \App\Helpers\CustomNotification::appNameOrBrand($lang);
    }

    /**
     * White-label resolver: a per-app value resolved DB-setting FIRST, then a
     * config/env fallback, then a neutral empty default. NEVER returns a
     * foreign-app literal. This is the single read path for every per-deploy
     * IDENTITY/endpoint value so a clone gets zero base-deployment values by leaving the
     * settings row blank, while the base deployment keeps working via its env/config.
     *
     * @param string $settingKey settings.key checked first
     * @param string|null $configFallback dot config key (e.g. 'app.senderId')
     * @param string|null $default neutral default when both are empty
     */
    public static function whiteLabel(string $settingKey, ?string $configFallback = null, $default = '')
    {
        $value = self::getSettingValue($settingKey);
        if ($value !== null && $value !== '') {
            return $value;
        }

        if ($configFallback !== null) {
            $cfg = config($configFallback);
            if ($cfg !== null && $cfg !== '') {
                return $cfg;
            }
        }

        return $default;
    }

    /**
     * getSettingValue() with an explicit cache bypass in front of it.
     *
     * The body below the forget() was a byte for byte copy of
     * getSettingValue() — same cache key (the bare setting key, so the two were
     * already sharing entries), same null-for-missing contract, same cold-boot
     * guard — but it was the copy that never received 238a2d9's fix, so it
     * still asked Schema::hasTable('settings') on every single call. That probe
     * is an INFORMATION_SCHEMA read over the whole schema (404 tables here),
     * and $forceRefresh defaults to TRUE, so the forget() guaranteed a closure
     * re-run and the probe was paid on EVERY call — for keys that have a row
     * just as much as for keys that do not. Measured over 5 calls: 5
     * INFORMATION_SCHEMA reads for a key with no row AND 5 for
     * 'points' (row present).
     *
     * Delegating rather than copying the memo keeps ONE fixed implementation,
     * exactly as getSettingCash() now does (5ebb4c3). The cache-bypass
     * semantics are deliberately untouched: every one of the twelve callers
     * leaves $forceRefresh on its default, and some of them are on protected paths,
     * so they must keep reading the live row. What
     * goes away is the schema probe, not the freshness.
     *
     * No default is baked in here on purpose. This getter is generic over keys
     * whose callers disagree about the default — `?: 2000` for
     * one amount key, `(int)` for the payout keys — so any default in the
     * closure would silently flip one of them.
     */
    public static function getSettingsValue($key, $forceRefresh = true)
    {
        if ($forceRefresh) {
            Cache::forget($key);
        }
        return self::getSettingValue($key);
    }
}
