<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Takes the two retired week settings (week_start, week_end) out of `settings` and `configs` once the week that was open has been frozen (#1314).
 * It is NOT a migration: a migration is recorded as run and applied by every deploy, and this one must wait for the freeze command and must be
 * run by hand, once per server (deploy/oneoff/retire-week-settings.php).
 *
 * ORDER: deploy the code, run the freeze (ranking:freeze-legacy-week, salary:freeze-legacy-week), THEN this. Each freeze command writes its own row (week_freeze_done_at.ranking, week_freeze_done_at.salary) into `settings`
 * when it has frozen every week it must; without BOTH rows this refuses and changes nothing. The freeze reads the OLD week
 * from the live rows or, after this ran, from the backup table (App\Support\LegacyWeekSetting).
 *
 * The copy into the backup table (value verbatim: source = the table, name, value) and the delete happen in ONE transaction: a failure leaves the
 * rows where they were. Nothing is dropped.
 */
final class RetireWeekSettings
{
    /** the two freeze commands each write their own row; BOTH must be there, or the setting could go before the other one froze */
    public const FREEZE_MARKS = ['week_freeze_done_at.ranking', 'week_freeze_done_at.salary'];

    private const KEYS = ['week_start', 'week_end'];

    /**
     * The file the deploy script writes when it puts this code on a server: the moment, as `Y-m-d H:i:s` in UTC, in `storage/app` (not in `settings`: nobody
     * can reach it from the panel). A freeze mark counts only if it is later than this, so without the file (or with a text that is not a date) nothing is retired.
     */
    public const DEPLOY_STAMP = 'app/week_sunday_deployed_at';

    /**
     * @param \DateTimeInterface|null $deployedAt when this code reached the server (the default: the stamp file DEPLOY_STAMP; none, or not a date, and every mark is missing); a mark written before it is not a mark
     * @param string|null $modulesPath the folder of the features to look through (the application's own by default; a test points it at a clean one)
     * @return array{status: string, rows: int, readers?: string[], backup?: bool} status: refused (a freeze mark is missing, or a feature still reads the setting) | nothing (no rows) | dry (would move rows) | moved
     */
    public static function run(bool $apply, ?string $modulesPath = null, ?\DateTimeInterface $deployedAt = null): array
    {
        if (self::missingMarks($deployedAt) !== []) {
            return ['status' => 'refused', 'rows' => 0];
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

        // the marks are read AGAIN under a lock, in the same transaction as the delete: a mark taken away between the first look and here stops it,
        // and nobody can change one while the rows move
        $deployed = $deployedAt ? \Carbon\CarbonImmutable::instance($deployedAt) : self::deployedAt();
        $done = DB::transaction(function () use ($deployed): bool {
            $have = DB::table('settings')->whereIn('key', self::FREEZE_MARKS)->lockForUpdate()->pluck('value', 'key')->all();
            if (self::badMarks($have, $deployed) !== []) {
                return false;
            }
            self::move('settings', 'key');
            self::move('configs', 'name');

            return true;
        });
        if (! $done) {
            return ['status' => 'refused', 'rows' => 0];
        }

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

    /**
     * The freeze marks that do not count: absent, empty, not a date of the form `Y-m-d H:i:s` (UTC, what the freeze commands write), written before this code
     * reached the server (a mark left by an earlier run or planted by hand), or in the future.
     *
     * @return string[]
     */
    public static function missingMarks(?\DateTimeInterface $deployedAt = null): array
    {
        if (! Schema::hasTable('settings')) {
            return self::FREEZE_MARKS;
        }

        $deployed = $deployedAt ? \Carbon\CarbonImmutable::instance($deployedAt) : self::deployedAt();

        return self::badMarks(DB::table('settings')->whereIn('key', self::FREEZE_MARKS)->pluck('value', 'key')->all(), $deployed);
    }

    /** the moment the deploy script wrote into DEPLOY_STAMP, or null when the file is not there or does not hold a date of the form `Y-m-d H:i:s` (UTC) */
    public static function deployedAt(): ?\Carbon\CarbonImmutable
    {
        $file = storage_path(self::DEPLOY_STAMP);
        $text = is_file($file) ? trim((string) @file_get_contents($file)) : '';
        $plain = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, new \DateTimeZone('UTC'));

        return $plain !== false && $plain->format('Y-m-d H:i:s') === $text ? \Carbon\CarbonImmutable::instance($plain) : null;
    }

    /**
     * @param array<string, mixed> $have key => value as stored
     * @return string[]
     */
    private static function badMarks(array $have, ?\Carbon\CarbonImmutable $deployed): array
    {
        if ($deployed === null) {
            return self::FREEZE_MARKS;
        }
        $now = \Carbon\CarbonImmutable::now('UTC');

        return array_values(array_filter(self::FREEZE_MARKS, function ($m) use ($have, $deployed, $now) {
            $value = trim((string) ($have[$m] ?? ''));
            // DateTimeImmutable answers false for a text that is not that form (Carbon would throw)
            $plain = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
            if ($plain === false || $plain->format('Y-m-d H:i:s') !== $value) {
                return true;
            }
            $at = \Carbon\CarbonImmutable::instance($plain);

            return $at->lessThanOrEqualTo($deployed) || $at->greaterThan($now->addMinutes(5));
        }));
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
