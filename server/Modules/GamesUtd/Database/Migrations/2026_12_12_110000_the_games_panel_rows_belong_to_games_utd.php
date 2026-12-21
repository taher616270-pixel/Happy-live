<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The games' menu rows and permissions were recorded in feature_panel_rows as the feature `games` (2026_10_20_100000, 2026_11_08_100000: their
 * bytes are kept). Since 2.3.0 the games are UTD Games' own pages, so the records are UTD Games': its switch hides them and its removal takes them,
 * the same as its other pages. A record that UTD Games already holds under the same key stays, and the `games` copy of it goes.
 *
 * A record only: no menu row, permission or role link is created, changed or removed. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }
        DB::transaction(function (): void {
            foreach (DB::table('feature_panel_rows')->where('feature_slug', 'games')->get(['id', 'kind', 'ref_key']) as $row) {
                $held = DB::table('feature_panel_rows')->where(['feature_slug' => 'games_utd', 'kind' => $row->kind, 'ref_key' => $row->ref_key])->exists();
                $held
                    ? DB::table('feature_panel_rows')->where('id', $row->id)->delete()
                    : DB::table('feature_panel_rows')->where('id', $row->id)->update(['feature_slug' => 'games_utd']);
            }
        });
    }

    public function down(): void
    {
        // nothing to undo: a record is not data; the pages are UTD Games' from 2.3.0 on
    }
};
