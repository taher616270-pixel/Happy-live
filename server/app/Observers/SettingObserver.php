<?php

namespace App\Observers;

use App\Helpers\CacheHelper;
use App\Models\Setting;
use App\Support\PanelColors;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SettingObserver
{
    public function saved(Setting $setting): void
    {
        $this->clearSettingCache($setting);
        $this->bumpThemeTimestamps($setting);
        $this->refreshCache();
    }

    public function deleted(Setting $setting): void
    {
        $this->clearSettingCache($setting);
        $this->refreshCache();
    }

    protected function clearSettingCache(Setting $setting): void
    {
        // Common owns the prefix. Hardcoding "settings.{key}" here put it in
        // two places, and the day one of them learns about a new namespaced key
        // and the other does not is the day a save stops invalidating what it
        // wrote.
        \App\Helpers\Common::forgetSettingCaches((string) $setting->key);
    }

    /**
     * Exact Setting keys the colours answer (colors + app-check) is built from: the six colours the panel owns (palette_<role>). The
     * bottom-bar icons are app icons (App\Support\AppIcons), not settings. Shared by the cache flush and the app-sync timestamp bump so
     * the two lists never drift apart. Every name here is a row that exists and that the answer reads. The other colour names the answer
     * still serves (card_color, text_primary_color, the *_grad fields, the bottom_nav_* colours) are fields of it, computed from the six:
     * they are not rows, and a write under one of those names changes nothing the phones paint.
     */
    protected function themeKeys(): array
    {
        $keys = array_map([PanelColors::class, 'key'], PanelColors::roles());
        return $keys;
    }

    /**
     * A save of what the colours answer is built from must make the mobile refetch it exactly once.
     * The app-check (VersionController) compares settings()->get('colors_updated_at') vs the
     * client's stored time, so we bump that same key via the SAME store
     * the check reads (settings.json). This is the single place that covers every
     * write path uniformly — Encore admin CRUD, SettingsController::update(),
     * updateAppConfig() — because they all persist through Setting::save().
     *
     * Only those keys trigger a bump: any other settings write, whatever its name (a key that ends in
     * _color is not a colour of the app), must not force every phone to fetch the colours again. A timestamp
     * bump is white-label safe (it only schedules a one-time refetch of already-published values).
     *
     * The bump is the clock, or one past the version already there when that is later (PanelColors::publish): two saves in one second
     * used to write the same number twice, and a phone that fetched between them was never told about the second.
     */
    protected function bumpThemeTimestamps(Setting $setting): void
    {
        if (!$this->isThemeKey((string) $setting->key)) {
            return;
        }

        // Drives cache_update.colors + cache_update.color_time (and .background) in app-check.
        PanelColors::publish();
    }

    /** Whether a saved key is one the colours answer is built from: the exact list above, no name pattern. */
    protected function isThemeKey(string $key): bool
    {
        return in_array($key, $this->themeKeys(), true);
    }

    protected function refreshCache(): void
    {
        Cache::forget('all_settings');

        // Every key below is a `settings` key: the one sanctioned forget drops
        // all its slots (bare, namespaced, ":absent").
        // 'app_title', 'firebase_config' and
        // 'all_settings' are derived/aggregate caches, not slots of a key.
        // The nav icons are read by the colours answer through those slots.
        foreach ($this->themeKeys() as $key) {
            \App\Helpers\Common::forgetSettingCaches($key);
        }

        Cache::forget('app_title');
        // AppServiceProvider::boot memoises the localized app title under this
        // name (a derived cache that is not a slot of any settings key).
        Cache::forget('settings.app_title_en');
        Cache::forget('settings.app_title_ar');
        foreach (['app_title_en', 'app_title_ar'] as $key) {
            \App\Helpers\Common::forgetSettingCaches($key);
        }

        // White-label identity / endpoint / storage keys. Each is read via
        // Common::getSettingValue (rememberForever under the bare key), so it must
        // be flushed when the admin saves the white-label page for the new value
        // to take effect without a deploy. (Storage creds also require a fresh
        // request to rebuild the storage disks in AppServiceProvider::boot.)
        $whiteLabelKeys = [
            'app_origin_name',
            'firebase_database_uri', 'firebase_project_name', 'notification_default_image',
            // Firebase app identity (served by /firebase-config, cached 300s).
            'firebase_web_api_key', 'firebase_auth_domain', 'firebase_phone_auth_enabled',
            'firebase_app_android_api_key', 'firebase_app_android_app_id',
            'firebase_app_android_sender_id', 'firebase_app_android_project_id',
            'firebase_app_android_bucket',
            'firebase_app_ios_api_key', 'firebase_app_ios_app_id',
            'firebase_app_ios_sender_id', 'firebase_app_ios_project_id',
            'firebase_app_ios_bucket',
            // Firebase WEB app identity (served by /firebase-config). Same flush
            // path so a panel save takes effect without a deploy.
            'firebase_app_web_api_key', 'firebase_app_web_app_id',
            'firebase_app_web_sender_id', 'firebase_app_web_project_id',
            'firebase_app_web_bucket', 'firebase_app_web_measurement_id', 'firebase_app_web_vapid_key',
        ];
        foreach ($whiteLabelKeys as $key) {
            \App\Helpers\Common::forgetSettingCaches($key);
        }

        // The /firebase-config response is cached as one blob; flush it so a
        // panel save of any Firebase identity key takes effect without a deploy.
        Cache::forget('firebase_config');

        CacheHelper::cacheSettings();
    }
}
