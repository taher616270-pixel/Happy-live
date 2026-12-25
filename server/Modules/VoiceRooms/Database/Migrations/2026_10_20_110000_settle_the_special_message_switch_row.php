<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app switch of the special message: the app_features row 'special_message'. A server that already runs voice rooms has the paid
 * message live, so its row lands OPEN; a database that never held a room is a fresh install and feature:install owns its switch
 * (CLOSED until feature:open). An existing row, open or closed, is never touched. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || DB::table('app_features')->where('slug', 'special_message')->exists()) {
            return;
        }
        if (! Schema::hasTable('rooms') || ! DB::table('rooms')->exists()) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Special Message Feature',
            'name_ar' => 'ميزة الرسالة المميزة',
            'slug' => 'special_message',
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
