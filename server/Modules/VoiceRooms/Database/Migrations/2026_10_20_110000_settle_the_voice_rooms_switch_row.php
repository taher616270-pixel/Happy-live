<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app switch of the voice rooms: the app_features row 'voice_rooms'. A server that already runs voice rooms has the feature live, so
 * its row lands OPEN (a closed row would take it down the moment this deploys); a database that has never held a room or a
 * user is a fresh install, and feature:install owns its switch (CLOSED until the owner runs feature:open).
 *
 * The two cases are told apart by what the server holds, never by a batch number. An existing row, open or closed, is never
 * touched. Safe to run any number of times.
 */
return new class extends Migration {
    private const PROBES = [
        'rooms',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('app_features')) {
            return;
        }
        if (DB::table('app_features')->where('slug', 'voice_rooms')->exists()) {
            return;
        }

        $inUse = false;
        foreach (self::PROBES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                $inUse = true;
                break;
            }
        }
        if (! $inUse) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Voice Rooms Feature',
            'name_ar' => 'ميزة الغرف الصوتية',
            'slug' => 'voice_rooms',
            'image' => null,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
