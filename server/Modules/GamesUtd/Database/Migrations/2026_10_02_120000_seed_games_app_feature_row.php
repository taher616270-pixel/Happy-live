<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The games get an open/close switch like the mall and the vips. The row is inserted OPEN (an update must not take
 * the games away) and an existing row's status is never written. The row is written directly, not via
 * AppFeatureSeeder: --migrate-first ships migrations only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_features')) {
            return;
        }

        $existing = DB::table('app_features')->where('slug', 'games')->first();

        // a base without this feature has no row for it (feature:install plants it); a build with the module on gets it as always
        // the module's switch in modules_statuses.json (read as data: a migration names no application class)
        $on = (function (string $module): bool {
            $file = config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
            $statuses = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

            return (bool) (($statuses ?: [])[$module] ?? false);
        });
        if ($existing === null && ! $on('Games')) {
            return;
        }

        if ($existing === null) {
            DB::table('app_features')->insert([
                'name'       => 'Games Feature',
                'name_ar'    => 'ميزة الألعاب',
                'slug'       => 'games',
                'image'      => null,
                'status'     => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $backfill = [];
        foreach (['name' => 'Games Feature', 'name_ar' => 'ميزة الألعاب'] as $column => $value) {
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
        if (!Schema::hasTable('app_features')) {
            return;
        }

        // Only if it still carries the default OPEN status — an owner-closed
        // row holds a decision, and a missing row reads as enabled
        // (AppFeatureService::isEnable), so deleting a closed row would
        // silently reopen the feature.
        DB::table('app_features')
            ->where('slug', 'games')
            ->where('status', 1)
            ->delete();
    }
};
