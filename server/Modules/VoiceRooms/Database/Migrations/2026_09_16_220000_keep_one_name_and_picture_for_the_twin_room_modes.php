<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modes 0 (live) and 3 (audio) are one row on the Room Modes page, and that row
 * edits a single name and picture stored on mode 0; mode 3 shows mode 0's
 * whenever it has none of its own. An install that stored a value on 3 before
 * the rows were merged can still show something on audio rooms the panel
 * never displays: a picture on both draws 0's in the panel and 3's in audio
 * rooms, and a name on both does the same. This leaves every install with ONE
 * value per pair, stored on 0:
 *
 *   both set          -> 3's row is deleted (0's is the one the panel shows)
 *   only 3 set        -> moved onto 0, 3's row deleted (nothing visible changes)
 *   only 0, or none   -> untouched
 *
 * The saves do the same from now on (RoomSettingsController::saveModes); this
 * is for the rows written before. Keys are frozen literals, not read from
 * RoomModeService, so the migration keeps meaning the same thing.
 */
return new class extends Migration
{
    private const PAIRS = [
        ['room_mode_image_0', 'room_mode_image_3'],
        ['room_mode_name_0', 'room_mode_name_3'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        foreach (self::PAIRS as [$keep, $drop]) {
            DB::transaction(function () use ($keep, $drop) {
                $values = DB::table('settings')
                    ->whereIn('key', [$keep, $drop])
                    ->lockForUpdate()
                    ->get(['key', 'value']);

                $kept    = trim((string) $values->where('key', $keep)->pluck('value')->filter(fn($v) => trim((string) $v) !== '')->first());
                $dropped = trim((string) $values->where('key', $drop)->pluck('value')->filter(fn($v) => trim((string) $v) !== '')->first());

                if ($dropped === '') {
                    return;
                }

                if ($kept === '') {
                    if ($values->where('key', $keep)->isNotEmpty()) {
                        DB::table('settings')->where('key', $keep)->update(['value' => $dropped, 'updated_at' => now()]);
                    } else {
                        DB::table('settings')->insert([
                            'key' => $keep, 'value' => $dropped, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }

                DB::table('settings')->where('key', $drop)->delete();
            });
        }

        // Every reader memoizes forever: the name/image rows as one entry
        // (meta()), each key under its bare name, and the whole table.
        Cache::forget('room_modes_meta'); // RoomModeService::meta(), frozen here
        foreach (self::PAIRS as $pair) {
            foreach ($pair as $key) {
                Cache::forget($key);
            }
        }
        Cache::forget('all_settings');
    }

    /** Not reversible: putting 3's value back re-creates the hidden picture. */
    public function down(): void
    {
    }
};
