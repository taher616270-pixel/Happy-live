<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The gifts feature's app switch is the app_features row 'gifts'. A server that already sends gifts must keep them on, and a fresh
 * install must leave the switch CLOSED until the owner opens it (feature:open). The two are told apart by what the server holds,
 * never by a batch number (a database built by one migrate run can be a live server):
 *  - a missing row is inserted OPEN when the server holds gift data (gift_logs or user_gifts has a row, or the catalogue has gifts)
 *    and CLOSED when it holds none;
 *  - an existing row is never touched, open or closed: it is the owner's switch.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('app_features')->where('slug', 'gifts')->exists()) {
            return;
        }

        $hasGiftData = DB::table('gift_logs')->exists() || DB::table('user_gifts')->exists() || DB::table('gifts')->exists();

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Gifts Feature',
            'name_ar' => 'ميزة الهدايا',
            'slug' => 'gifts',
            'status' => $hasGiftData ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
