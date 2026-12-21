<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mode 4 (Game) is gone from the room-mode catalogue. Its switch, name and image rows belong to no mode, so they are
 * deleted by exact key.
 */
return new class extends Migration
{
    private const KEYS = ['room_mode_4', 'room_mode_name_4', 'room_mode_image_4'];

    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->whereIn('key', self::KEYS)->delete();

        // Every reader memoizes forever: each key under its bare name
        // (getSettingCash), the whole table (all_settings) and the mode
        // name/image rows as one entry (meta()).
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
        Cache::forget('all_settings');
        Cache::forget('room_modes_meta'); // RoomModeService::meta(), frozen here
    }

    /** Not reversible: there is no mode 4 left for these rows to configure. */
    public function down(): void
    {
    }
};
