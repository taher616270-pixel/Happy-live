<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app switch of the word filter: the app_features row 'word_filter'. A server that already holds words has the filter live, so
 * its row lands OPEN (a closed row would take it down the moment this deploys); a database with no word is a fresh install, and
 * feature:install owns its switch (CLOSED until the owner runs feature:open).
 *
 * The two cases are told apart by what the server holds, never by a batch number. An existing row, open or closed, is never
 * touched. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('sensitive_words')) {
            return;
        }
        if (DB::table('app_features')->where('slug', 'word_filter')->exists()) {
            return;
        }
        if (! DB::table('sensitive_words')->exists()) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Word Filter',
            'name_ar' => 'فلتر الكلمات',
            'slug' => 'word_filter',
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
