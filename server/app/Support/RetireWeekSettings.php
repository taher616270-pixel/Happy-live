<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Takes the two retired week settings (week_start, week_end) out of `settings` and `configs` once the week that was open has been frozen.
 * It is NOT a migration: a migration is recorded as run and applied by every deploy, and this one is run by hand, once per server.
 *
 * ORDER: deploy the code (the upgrade runs the migration FREEZE_MIGRATION, which freezes the open week into `week_cutover` by itself, or decides there
 * is nothing to freeze), THEN this. Without that migration recorded as run it refuses and changes nothing: the migration reads the old week from the live
 * rows or, after this ran, from the backup table (App\Support\LegacyWeekSetting), and it must have read them first.
 *
 * The copy into the backup table (value verbatim: source = the table, name, value) and the delete happen in ONE transaction: a failure leaves the
 * rows where they were. Nothing is dropped.
 */
final class RetireWeekSettings
{
    /** the migration that freezes the open week (writes `week_cutover` when there is one to carry); the rows are retired only after it ran */
    public const FREEZE_MIGRATION = '2026_12_03_100000_freeze_the_open_week_once_for_the_fixed_sunday_week';

    private const KEYS = ['week_start', 'week_end'];

    /**
     * @param string|null $modulesPath the folder of the features to look through (the application's own by default; a test points it at a clean one)
     * @return array{status: string, rows: int, readers?: string[], backup?: bool, migration?: bool} status: refused (the freeze migration has not run, or a feature still reads the setting) | nothing (no rows) | dry (would move rows) | moved
     */
    public static function run(bool $apply, ?string $modulesPath = null): array
    {
        if (! self::freezeRan()) {
            return ['status' => 'refused', 'rows' => 0, 'migration' => true];
        }

        // the rows are the answer of any feature that still reads them: Ranking falls to Monday and the weekly-ranking schedule moves a day once they are gone
        $readers = self::featuresStillReading($modulesPath);
        if ($readers !== []) {
            return ['status' => 'refused', 'rows' => 0, 'readers' => $readers];
        }

        $count = self::count('settings', 'key') + self::count('configs', 'name');
        if ($count === 0) {
            return ['status' => 'nothing', 'rows' => 0];
        }
        // the backup already holds the old week: rows in `settings` now were planted after it, and a second copy would make two answers for one name
        if (Schema::hasTable(LegacyWeekSetting::BACKUP) && DB::table(LegacyWeekSetting::BACKUP)->count() > 0) {
            return ['status' => 'refused', 'rows' => $count, 'backup' => true];
        }
        if (! $apply) {
            return ['status' => 'dry', 'rows' => $count];
        }

        if (! Schema::hasTable(LegacyWeekSetting::BACKUP)) {
            Schema::create(LegacyWeekSetting::BACKUP, function ($table) {
                $table->id();
                $table->string('source', 20);
                $table->string('name', 100);
                $table->text('value');
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        DB::transaction(function (): void {
            self::move('settings', 'key');
            self::move('configs', 'name');
        });

        foreach (self::KEYS as $key) {
            \App\Services\SettingsService::forgetSettingCaches($key);
        }
        Cache::forget('all_settings');
        Cache::forget('all_configs');

        return ['status' => 'moved', 'rows' => $count];
    }

    /**
     * The files of the features (not their tests or migrations) that still name week_start or week_end: the same check as NoFeatureReadsTheRetiredWeekSettingsTest.
     *
     * @return string[] paths relative to the modules folder
     */
    public static function featuresStillReading(?string $modulesPath = null): array
    {
        $root = str_replace(chr(92), '/', $modulesPath ?? base_path('Modules'));
        if (! is_dir($root)) {
            return [];
        }
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/') || str_contains($path, '/Database/Migrations/')) {
                continue;
            }
            if (preg_match('/week_start|week_end/', (string) file_get_contents($path))) {
                $hits[] = substr($path, strlen($root) + 1);
            }
        }
        sort($hits);

        return $hits;
    }

    /** the freeze migration is recorded as run (a server that never ran it has not frozen its open week yet) */
    public static function freezeRan(): bool
    {
        return Schema::hasTable('migrations') && DB::table('migrations')->where('migration', self::FREEZE_MIGRATION)->exists();
    }

    private static function count(string $table, string $column): int
    {
        return Schema::hasTable($table) ? DB::table($table)->whereIn($column, self::KEYS)->count() : 0;
    }

    private static function move(string $table, string $column): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $rows = DB::table($table)->whereIn($column, self::KEYS)->lockForUpdate()->get();
        foreach ($rows as $row) {
            DB::table(LegacyWeekSetting::BACKUP)->insert([
                'source' => $table,
                'name' => $row->{$column},
                'value' => (string) $row->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($rows->isNotEmpty()) {
            DB::table($table)->whereIn($column, self::KEYS)->delete();
        }
    }
}
