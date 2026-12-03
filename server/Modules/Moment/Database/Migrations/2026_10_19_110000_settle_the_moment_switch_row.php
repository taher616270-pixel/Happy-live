<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The moments feature's app switch is the app_features row 'moments' (the catalogue name; the row used to be called 'moment').
 * The base seeder used to insert the old row OPEN on every install; that was right for a server that already ran the moments,
 * and it is wrong for feature:install on an empty server, which must leave the switch CLOSED until the owner opens it
 * (feature:open). The seeder no longer carries a row; this does.
 *
 * Told apart by what the server holds, never by a batch number (a database built by one migrate run can be a live server):
 *  - a server that has the old 'moment' row gets 'moments' with the same status (the owner's decision travels with the
 *    feature; the old row is left where it is, nothing reads it any more);
 *  - otherwise the row is inserted open when the server has moments (any row in `moment`), closed when it has none;
 *  - an existing 'moments' row is never touched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('app_features')->where('slug', 'moments')->exists()) {
            return;
        }

        $old = DB::table('app_features')->where('slug', 'moment')->first(['status', 'image']);

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Moment Feature',
            'name_ar' => 'ميزة اللحظات',
            'slug' => 'moments',
            'image' => $old->image ?? 'images/app_features/moment.svg',
            'status' => $old !== null ? (int) $old->status : (DB::table('moment')->exists() ? 1 : 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
