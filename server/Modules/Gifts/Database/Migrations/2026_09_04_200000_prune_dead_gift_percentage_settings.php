<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-09-04 — three verified-dead knobs, removed from the panel and the
 * DB rows that back them:
 *
 * - `configs.platform_share`: zero code reads it for the actual gift split —
 *   `SendGiftService::buildRow()` hardcodes platform_obtain to 0.0 regardless
 *   of this value. It only rendered as an editable field on the Gift Settings
 *   page (admin.ovip-config save route), promising a cut that never applied.
 *
 * - `settings.app_wallet_lucky_gift` / `settings.owner_lucky_gift`: the only
 *   reader is `getGiftPercentage()`, called ONLY from GiftLoadTestService
 *   (the admin stress-test tool), never from the real send-gift path. The
 *   admin settings views never rendered inputs for either key. The real path
 *   (UpdateUserDataWhenSendGift) reads `host_lucky_gift` exclusively, which
 *   this migration does NOT touch.
 *
 * These rows were mostly already gone (a prior migration —
 * 2026_06_12_000001_prune_fairluck_settings — deleted the two `settings` rows
 * as a side effect of an unrelated FairLuck cleanup); this migration is the
 * explicit, documented removal for `platform_share` and a defensive no-op
 * everywhere the `settings` rows are already absent.
 */
return new class extends Migration
{
    private const CONFIG_KEY = 'platform_share';
    private const CONFIG_DEFAULT_VALUE = '10';

    private const SETTING_KEYS_AND_DEFAULTS = [
        'app_wallet_lucky_gift' => '80',
        'owner_lucky_gift' => '10',
    ];

    public function up(): void
    {
        DB::table('configs')->where('name', self::CONFIG_KEY)->delete();
        Cache::forget(self::CONFIG_KEY);
        Cache::forget('all_configs');

        DB::table('settings')->whereIn('key', array_keys(self::SETTING_KEYS_AND_DEFAULTS))->delete();
        foreach (array_keys(self::SETTING_KEYS_AND_DEFAULTS) as $key) {
            Cache::forget($key);
            Cache::forget("percentage_{$key}");
        }
    }

    public function down(): void
    {
        DB::table('configs')->insertOrIgnore([
            'name' => self::CONFIG_KEY,
            'value' => self::CONFIG_DEFAULT_VALUE,
            'desc' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget(self::CONFIG_KEY);
        Cache::forget('all_configs');

        // `settings.key` has no unique constraint (see the settings_key_index
        // migration), so insertOrIgnore would not dedupe here — guard with an
        // explicit existence check instead, to stay idempotent under a
        // migrate -> rollback -> migrate cycle.
        foreach (self::SETTING_KEYS_AND_DEFAULTS as $key => $value) {
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget($key);
            Cache::forget("percentage_{$key}");
        }
    }
};
