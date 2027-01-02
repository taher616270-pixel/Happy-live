<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The families' app switch is the app_features row 'families' (appFeatureEnable:families gates every route of the feature).
 * AppFeatureSeeder carried it (and 2026_09_14_120000 ran that seeder) until the families became a module; the row is the
 * feature's own now. Same shape the seeder had: insert it OPEN when missing (a server that has
 * families uses them, and a row landing closed would take them down), and never write `status` on a row that exists. The next migrations
 * (2026_10_20_110000) close the row on a fresh install.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_features')) {
            return;
        }

        $existing = DB::table('app_features')->where('slug', 'families')->first();

        if ($existing === null) {
            DB::table('app_features')->insert([
                'name' => 'Families Feature',
                'name_ar' => 'ميزة العائلات',
                'slug' => 'families',
                'image' => null,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $backfill = [];
        foreach (['name' => 'Families Feature', 'name_ar' => 'ميزة العائلات'] as $column => $value) {
            if ($existing->{$column} === null || trim((string) $existing->{$column}) === '') {
                $backfill[$column] = $value;
            }
        }

        if ($backfill !== []) {
            DB::table('app_features')->where('id', $existing->id)->update($backfill + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_features')) {
            return;
        }

        // Only while it still carries the default OPEN status: an owner-closed row holds a decision, and a missing row reads as
        // enabled (AppFeatureService::isEnable), so deleting a closed row would silently reopen the feature.
        DB::table('app_features')->where('slug', 'families')->where('status', 1)->delete();
    }
};
