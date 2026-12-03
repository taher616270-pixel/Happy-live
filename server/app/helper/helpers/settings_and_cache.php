<?php

use App\Classes\AppSetting;
use App\Helpers\Common;
use Illuminate\Support\Facades\Http;

// Split from app/helper/helpers.php.
// Settings/cache readers, entity feature gates, and the reverse-geocode
// lookup. Bodies unchanged.

if (!function_exists('settings')) {

    function settings(): AppSetting
    {
        // Resolve a REQUEST-SCOPED AppSetting so settings.json is read from
        // disk once per request (the resource calls settings() ~6 times) yet
        // re-read fresh on the next request. Octane flushes scoped instances
        // between requests, so runtime toggles (feature switches, version
        // bumps via VersionController) are never served stale across requests.
        // set()/remove() re-read the live file under a lock, so writes are
        // always based on fresh on-disk content regardless of this memo.
        return app(AppSetting::class);
    }
}

if (!function_exists('getSettingCash')) {
    /**
     * Byte for byte the read Common::getSettingValue() already performs: same
     * cache key (the bare setting key), same null-for-missing contract. The two
     * were sharing cache entries while keeping two copies of the body, and this
     * copy still carried the bug 238a2d9 fixed in the other one.
     *
     * rememberForever() cannot store a null - Laravel reads the stored null back
     * as "not cached" - so every lookup of a key with no row re-ran the closure
     * and paid Schema::hasTable('settings') again: an INFORMATION_SCHEMA read
     * over the whole schema, 403 tables, measured 7.6 ms. Forever, not
     * once.
     *
     * `some_flag` is exactly such a key - no row on the installs measured - and it is
     * read once per my-data, once per user-app-setting and twice per bootstrap.
     * Measured against a production database: 9.44 ms and 2 queries per
     * call, against 0.551 ms and 0 queries for a key that does cache.
     *
     * Delegating rather than copying the memo keeps ONE fixed implementation of
     * a read that was already identical. A `?? default` baked into the closure
     * is deliberately NOT used here: this getter is generic over keys whose
     * callers disagree about the default (`?? 0` for a counter flag, `?? true`
     * for a feature switch), so any default baked into the closure would
     * silently flip one of them.
     */
    function getSettingCash($key)
    {
        return Common::getSettingValue($key);
    }
}

if (!function_exists('getFavIcon')) {
    function getFavIcon(): ?string
    {
        // The setting itself is cached (SettingsService); the URL built from it is not: it carries the host and scheme of the request that
        // built it, so a copy kept for good would send https pages to the http address the site was first opened on.
        $favIcon = \App\Services\SettingsService::getSettingValue('app_fav_icon');

        if ($favIcon) {
            return getImagePath($favIcon);
        }

        // No favicon configured yet: a neutral, brand-free placeholder that exists in the repo.
        return asset('images/brand-placeholder.svg');
    }
}

if (!function_exists('getAppLogo')) {
    function getAppLogo(): string
    {
        // The setting itself is cached (SettingsService); the URL built from it is not: it carries the host and scheme of the request that
        // built it, so a copy kept for good would send https pages to the http address the site was first opened on.
        $logo = \App\Services\SettingsService::getSettingValue('app_logo');

        if ($logo) {
            return getImagePath($logo);
        }

        // No logo configured yet: a neutral, brand-free placeholder that exists in the repo.
        return asset('images/brand-placeholder.svg');
    }
}

