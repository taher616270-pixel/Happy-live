<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * room_cup and room_cup_setting have no reader: the room cup was replaced by the room target (2026-09-05) and only the base's
 * OperatingSettingsDefaultsSeeder still planted the two rows (removed there, owner decision 2026-10-23: the base seeds nothing of a
 * feature). This removes the rows older installs carry in `settings`. The values are written to the log before the delete so they can
 * be put back by hand; down() restores the rows with their seeded value.
 */
return new class extends Migration
{
    private const KEYS = ['room_cup' => '1', 'room_cup_setting' => '1'];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $rows = DB::table('settings')->whereIn('key', array_keys(self::KEYS))->get(['key', 'value']);

        if ($rows->isNotEmpty()) {
            Log::warning('dropping the unread room cup settings rows', ['rows' => $rows->pluck('value', 'key')->all()]);
            DB::table('settings')->whereIn('key', array_keys(self::KEYS))->delete();
        }

        foreach (array_keys(self::KEYS) as $key) {
            Cache::forget($key);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        foreach (self::KEYS as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget($key);
        }
    }
};
