<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The families' app switch is the app_features row 'families'. 2026_10_20_090000 inserts it OPEN whenever the module's
 * migrations run, and that is right for a server that already has families live. It is wrong for feature:install on an empty
 * server, which must leave the switch CLOSED until the owner opens it (feature:open).
 *
 * The two cases are told apart by what the server holds, never by a batch number (a database built by one migrate run can be a
 * live server). The row is closed only when ALL of these are true:
 *  - nobody ever made a family: families and family_user are empty,
 *  - the row is untouched (created_at = updated_at) and open,
 *  - the row was created in this very run (the last ten minutes), so it is the one 2026_10_20_090000 has just inserted and not
 *    one a live server had before.
 * Anything else leaves the row as it is. A missing row is inserted open when the server has family data, closed when it has none.
 */
return new class extends Migration {
    public function up(): void
    {
        $hasFamilyData = DB::table('families')->exists() || DB::table('family_user')->exists();
        $row = DB::table('app_features')->where('slug', 'families')->first(['status', 'created_at', 'updated_at']);

        if ($row === null) {
            DB::table('app_features')->insertOrIgnore([
                'name' => 'Families Feature',
                'name_ar' => 'ميزة العائلات',
                'slug' => 'families',
                'status' => $hasFamilyData ? 1 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $justInserted = (string) $row->created_at === (string) $row->updated_at
            && strtotime((string) $row->created_at) >= time() - 600;

        if (! $hasFamilyData && (int) $row->status === 1 && $justInserted) {
            DB::table('app_features')->where('slug', 'families')->where('status', 1)
                ->whereColumn('created_at', 'updated_at')->update(['status' => 0]);
        }
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
