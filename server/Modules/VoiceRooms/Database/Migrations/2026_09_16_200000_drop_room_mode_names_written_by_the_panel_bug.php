<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the room-mode names the owner never typed.
 *
 * Until fadc6d50 the Room Modes page built its rows with `$mode + [...]`. PHP's
 * `+` keeps the LEFT value, so each name box was pre-filled with the mode's
 * internal stream name, and any save of the page stored that stream name as the
 * mode's display name. On reference install (measured 2026-09-16) room_mode_name_3..9 held
 * exactly `topCenter`, `game`, `cinema`, `seats2`, `seats22`, `eight`, `seats8`,
 * and RoomModeService::label() published "topCenter" to the app instead of the
 * shipped label -- and, since modes 0 and 3 share a name, hid the "Mode 9" the
 * owner set on mode 0 from every audio room.
 *
 * A row is deleted ONLY when its value is byte-for-byte the internal name of
 * its own mode. The comparison is done in PHP with ===, not in SQL: settings.value
 * is compared under a case-insensitive collation, which would also match a name
 * the owner actually chose, like "Party". A missing row means "use the shipped
 * label", the same as the empty value the panel stores, so nothing else changes.
 *
 * The map is a frozen copy on purpose. RoomModeService::MODES is free to change;
 * this migration has to keep deleting only what the bug wrote.
 */
return new class extends Migration
{
    private const WRITTEN_BY_THE_BUG = [
        'room_mode_name_0' => 'topCenter',
        'room_mode_name_1' => 'party',
        'room_mode_name_2' => 'seats12',
        'room_mode_name_3' => 'topCenter',
        'room_mode_name_4' => 'game',
        'room_mode_name_5' => 'cinema',
        'room_mode_name_6' => 'seats2',
        'room_mode_name_7' => 'seats22',
        'room_mode_name_8' => 'eight',
        'room_mode_name_9' => 'seats8',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $ids = DB::table('settings')
            ->whereIn('key', array_keys(self::WRITTEN_BY_THE_BUG))
            ->get(['id', 'key', 'value'])
            ->filter(fn($row) => $row->value === self::WRITTEN_BY_THE_BUG[$row->key])
            ->pluck('id')
            ->all();

        if (!$ids) {
            return;
        }

        DB::table('settings')->whereIn('id', $ids)->delete();

        // Every reader memoizes forever: the name rows as one entry (meta()),
        // each key under its bare name (getSettingCash) and the whole table
        // (all_settings). Any one left behind keeps serving the deleted name.
        Cache::forget('room_modes_meta'); // RoomModeService::meta(), frozen here
        foreach (array_keys(self::WRITTEN_BY_THE_BUG) as $key) {
            Cache::forget($key);
        }
        Cache::forget('all_settings');
    }

    /**
     * Not reversible, and deliberately so: the deleted values are names nobody
     * chose, and putting them back re-publishes "topCenter" to the app.
     */
    public function down(): void
    {
    }
};
