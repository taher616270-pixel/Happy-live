<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * user_settings.show_entrance is "show the entrance effect (and the waterfall) of the person who walks in", default 1. It was dropped as dead
 * (the store's 2026_11_07_110000) but the app still reads it from change_room_effect, and a missing key reads as OFF there: the entrance and the
 * waterfall were closed for everybody. The gifts own the effect that plays it, so the gifts own the switch again.
 *
 * The column comes back as tinyint(1) DEFAULT 1, so every row that had no choice of its own reads ON. The people who had switched it off before the
 * drop are put back from f_mall__user_settings_entrance_backup_20261107 (the store's copy of every row whose value was not 1): a saved 0 is
 * restored as 0; a saved NULL was never a choice and stays ON. A column that is already there is kept as it is, and only the rows still at 1
 * are restored. Migrations run once; run again by hand it restores the saved 0 again, so a person who switched back ON in between is switched
 * OFF again by the second run. Nothing is ever dropped.
 */
return new class extends Migration
{
    private const BACKUP = 'f_mall__user_settings_entrance_backup_20261107';

    public function up(): void
    {
        if (! Schema::hasTable('user_settings')) {
            return;
        }

        require_once base_path('database/migrations/support/AddsTableColumns.php');
        \Database\Migrations\Support\AddsTableColumns::add('user_settings', [
            'show_entrance' => 'tinyint(1) DEFAULT 1',
        ]);

        if (! Schema::hasTable(self::BACKUP) || ! Schema::hasColumn(self::BACKUP, 'show_entrance')) {
            return;
        }

        DB::table('user_settings as s')
            ->join(self::BACKUP . ' as b', 'b.id', '=', 's.id')
            ->where('b.show_entrance', 0)
            ->where('s.show_entrance', 1)
            ->update(['s.show_entrance' => 0]);
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
