<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The first screen of the app moves from the setting `default_screen` (which the panel wrote, and the voice rooms answered to the app) to `home_screen`
 * (the base's own: HomeScreens). A server whose `default_screen` names one of the four home pages (audio_room, live, moments, reel) gets the same
 * choice under the new key; any other value (a server that never chose, or an older value) is left alone: the answer then falls to the older key or
 * to the first open feature, exactly what the phones open on today. A `home_screen` that already exists is never touched, and a second run changes nothing.
 * The older row is kept: a base from before this still reads it.
 */
return new class extends Migration
{
    private const MAP = ['audio_room' => 'room', 'live' => 'live', 'moments' => 'moment', 'reel' => 'reels'];

    public function up(): void
    {
        if (! Schema::hasTable('settings') || DB::table('settings')->where('key', 'home_screen')->exists()) {
            return;
        }
        $older = DB::table('settings')->where('key', 'default_screen')->value('value');
        $id = is_string($older) ? (self::MAP[$older] ?? null) : null;
        if ($id === null) {
            return;
        }
        DB::table('settings')->insert(['key' => 'home_screen', 'value' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('home_screen');
        Cache::forget('home_screen:absent'); // a read before this run may have remembered "no such row" (SettingsService)
        Cache::forget('all_settings');
    }

    public function down(): void
    {
        // the choice of the admin is never deleted on a rollback
    }
};
