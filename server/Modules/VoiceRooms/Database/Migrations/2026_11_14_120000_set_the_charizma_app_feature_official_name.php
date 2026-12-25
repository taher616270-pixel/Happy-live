<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app_features card of this feature carries the official English name ('Charisma'), the one in Resources/lang/en/feature.php.
 * The seeder never rewrites a row that exists, so the row already there is brought to it (name and name_ar, each only while it still holds the old name). Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features')) {
            return;
        }

        // each column on its own, and only while it still holds the name the seeder or the old migration wrote: a name the admin set stays
        DB::table('app_features')->where('slug', 'charizma')->where('name', 'Charizma Feature')->update(['name' => 'Charisma']);
        DB::table('app_features')->where('slug', 'charizma')->whereIn('name_ar', ['Charizma Feature', 'ميزة الكاريزما'])->update(['name_ar' => 'Charisma']);
    }

    public function down(): void
    {
        // nothing to undo: the name is the official one
    }
};
