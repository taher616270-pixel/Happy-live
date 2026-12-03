<?php

namespace Tests\Feature\Admin;

use App\Support\LegacyWeekSetting;
use App\Support\RetireWeekSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The one reader of the week a server had before it became Sunday to Saturday (#1314): the live row, else the backup RetireWeekSettings made
 * (value kept verbatim, settings before configs), else the old default Monday to Sunday.
 */
class LegacyWeekSettingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        foreach (glob(sys_get_temp_dir() . '/retire-week-*') ?: [] as $d) {
            $this->rmTree($d);
        }
        parent::tearDown();
    }

    private function rmTree(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rmTree($p . '/' . $f);
                }
            }
            rmdir($p);
        } else {
            unlink($p);
        }
    }

    private function wipe(): void
    {
        DB::table('settings')->whereIn('key', array_merge(['week_start', 'week_end'], RetireWeekSettings::FREEZE_MARKS))->delete();
        DB::table('configs')->whereIn('name', ['week_start', 'week_end'])->delete();
        if (Schema::hasTable(LegacyWeekSetting::BACKUP)) {
            Schema::drop(LegacyWeekSetting::BACKUP);
        }
        Cache::flush();
    }

    private function migrate(): void
    {
        $this->marks();
        $this->assertSame('moved', $this->retire(true)['status']);
    }

    private string $cleanModules = '';

    /** the retiring, looked at a modules folder that no feature reads the setting from (the real tree still has Ranking, RankingReward, AgencyApp) */
    private function retire(bool $apply, ?string $modules = null): array
    {
        if ($this->cleanModules === '') {
            $this->cleanModules = sys_get_temp_dir() . '/retire-week-clean-' . bin2hex(random_bytes(4));
            mkdir($this->cleanModules . '/Ranking/Services', 0777, true);
            file_put_contents($this->cleanModules . '/Ranking/Services/X.php', "<?php
// reads nothing
");
        }

        return RetireWeekSettings::run($apply, $modules ?? $this->cleanModules, now('UTC')->subDay());
    }

    private function cleanModulesPath(): string
    {
        $this->retire(false);

        return $this->cleanModules;
    }

    private function marks(string ...$only): void
    {
        foreach ($only ?: RetireWeekSettings::FREEZE_MARKS as $m) {
            $this->setting($m, now('UTC')->subMinutes(5)->format('Y-m-d H:i:s'));
        }
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_without_the_freeze_mark_nothing_moves_not_even_on_apply(): void
    {
        $this->setting('week_start', 'saturday');
        $this->setting('week_end', 'friday');
        DB::table('configs')->insert(['name' => 'week_start', 'value' => 'THURSDAY', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('refused', $this->retire(true)['status']);
        $this->assertSame('refused', $this->retire(false)['status']);

        $this->assertSame(2, DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->count(), 'the settings rows are still there');
        $this->assertSame(1, DB::table('configs')->where('name', 'week_start')->count(), 'the configs row is still there');
        $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP), 'no backup table was even made');
    }

    public function test_one_freeze_mark_is_not_enough_whichever_one_it_is(): void
    {
        foreach (RetireWeekSettings::FREEZE_MARKS as $written) {
            DB::table('settings')->whereIn('key', RetireWeekSettings::FREEZE_MARKS)->delete();
            $this->setting('week_start', 'saturday');
            $this->marks($written);

            $this->assertSame('refused', $this->retire(true)['status'], "only {$written} is there");
            $this->assertSame('refused', $this->retire(false)['status']);
            $this->assertSame(array_values(array_diff(RetireWeekSettings::FREEZE_MARKS, [$written])), RetireWeekSettings::missingMarks(now('UTC')->subDay()));
            $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count(), 'the row is still there');
            $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP), 'no backup table was made');
        }
    }

    public function test_both_freeze_marks_let_it_run(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();

        $this->assertSame([], RetireWeekSettings::missingMarks(now('UTC')->subDay()));
        $this->assertSame(['status' => 'dry', 'rows' => 1], $this->retire(false));
        $this->assertSame('moved', $this->retire(true)['status']);
        $this->assertSame(0, DB::table('settings')->where('key', 'week_start')->count());
    }

    public function test_a_feature_that_still_reads_the_setting_stops_the_retiring_with_both_marks_there(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $dirty = sys_get_temp_dir() . '/retire-week-dirty-' . bin2hex(random_bytes(4));
        mkdir($dirty . '/Ranking/Services', 0777, true);
        file_put_contents($dirty . '/Ranking/Services/RankingScoreService.php', "<?php\n\$v = Common::getSettingValue('week_start');\n");
        mkdir($dirty . '/Ranking/Tests', 0777, true);
        file_put_contents($dirty . '/Ranking/Tests/T.php', "<?php\n// week_end in a test is not a reader\n");

        $result = $this->retire(true, $dirty);

        $this->assertSame('refused', $result['status']);
        $this->assertSame(['Ranking/Services/RankingScoreService.php'], $result['readers']);
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count(), 'the row is still there');
        $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP));
        $this->assertSame('refused', $this->retire(false, $dirty)['status'], 'a dry run says the same');
    }

    public function test_the_real_tree_is_judged_by_default_so_the_command_cannot_skip_the_check(): void
    {
        if (RetireWeekSettings::featuresStillReading() === []) {
            $this->markTestSkipped('no feature reads the setting any more: the default tree is clean');
        }
        $this->setting('week_start', 'saturday');
        $this->marks();
        $this->withStamp(now('UTC')->subDay()->format('Y-m-d H:i:s'), function () {
            $this->assertSame(RetireWeekSettings::featuresStillReading(), RetireWeekSettings::run(true)['readers'] ?? []);
        });
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count());
    }
    /** @return array<string, array{0: callable(): string}> */
    public static function badMarkValues(): array
    {
        return [
            'not a date' => [fn () => 'done'],
            'a date without the time' => [fn () => now('UTC')->subMinutes(5)->format('Y-m-d')],
            'an impossible date' => [fn () => '2026-02-31 10:00:00'],
            'the year 2099' => [fn () => '2099-01-01 00:00:00'],
            'written before the code was deployed' => [fn () => now('UTC')->subDays(3)->format('Y-m-d H:i:s')],
            'ISO with a zone' => [fn () => now('UTC')->subMinutes(5)->toIso8601String()],
        ];
    }

    /** @dataProvider badMarkValues */
    public function test_a_mark_that_is_not_a_valid_date_after_the_deploy_is_no_mark(callable $value): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $this->setting(RetireWeekSettings::FREEZE_MARKS[1], $value());

        $this->assertSame([RetireWeekSettings::FREEZE_MARKS[1]], RetireWeekSettings::missingMarks(now('UTC')->subDay()));
        $this->assertSame('refused', $this->retire(true)['status']);
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count(), 'the row is still there');
    }
    public function test_the_backup_is_read_first_so_a_row_planted_after_it_changes_nothing(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $this->assertSame('moved', $this->retire(true)['status']);

        $this->setting('week_start', 'wednesday');
        $read = LegacyWeekSetting::read();

        $this->assertSame('SATURDAY', $read['start'], 'the answer is the backup, not the row planted later');
        $this->assertSame('backup', $read['source']);
    }

    public function test_a_second_copy_is_refused_when_the_backup_already_has_rows_and_new_rows_were_planted(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $this->assertSame('moved', $this->retire(true)['status']);

        $this->setting('week_start', 'wednesday');
        $this->setting('week_end', 'tuesday');

        $this->assertSame('refused', $this->retire(true)['status']);
        $this->assertSame('refused', $this->retire(false)['status']);
        $this->assertSame(2, DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->count(), 'nothing was moved or deleted');
        $this->assertSame(1, DB::table(LegacyWeekSetting::BACKUP)->count(), 'the backup is as it was');
    }
    public function test_the_marks_are_read_under_a_lock_inside_the_transaction_that_moves_the_rows(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = strtolower($q->sql) . ' | ' . implode(',', array_map('strval', $q->bindings));
        });

        $this->assertSame('moved', $this->retire(true)['status']);

        $locked = array_filter($queries, fn ($q) => str_contains($q, 'from `settings`') && str_contains($q, 'for update') && str_contains($q, 'week_freeze_done_at.ranking'));
        $this->assertNotEmpty($locked, 'the freeze marks were selected FOR UPDATE');
    }

    public function test_a_mark_taken_away_after_the_first_look_stops_the_move(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $fired = false;
        DB::listen(function ($q) use (&$fired) {
            // the count of the rows to move runs right after the first look at the marks: the other freeze command's row goes at that moment
            if (! $fired && str_contains(strtolower($q->sql), 'count(*)') && in_array('week_start', $q->bindings, true)) {
                $fired = true;
                DB::table('settings')->where('key', RetireWeekSettings::FREEZE_MARKS[1])->delete();
            }
        });

        $result = $this->retire(true);

        $this->assertTrue($fired, 'the mark was taken away in between');
        $this->assertSame('refused', $result['status']);
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count(), 'the row was not moved');
        $this->assertSame(0, Schema::hasTable(LegacyWeekSetting::BACKUP) ? DB::table(LegacyWeekSetting::BACKUP)->count() : 0, 'nothing reached the backup');
    }
    private function withStamp(?string $text, callable $run): void
    {
        $file = storage_path(RetireWeekSettings::DEPLOY_STAMP);
        $kept = is_file($file) ? file_get_contents($file) : null;
        try {
            $text === null ? @unlink($file) : file_put_contents($file, $text);
            $run();
        } finally {
            $kept === null ? @unlink($file) : file_put_contents($file, $kept);
        }
    }

    public function test_without_a_deploy_stamp_every_mark_is_missing_and_nothing_moves(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();

        $this->withStamp(null, function () {
            $this->assertNull(RetireWeekSettings::deployedAt());
            $this->assertSame(RetireWeekSettings::FREEZE_MARKS, RetireWeekSettings::missingMarks());
            $this->assertSame('refused', RetireWeekSettings::run(true, $this->cleanModulesPath())['status']);
            $this->assertSame('refused', RetireWeekSettings::run(false, $this->cleanModulesPath())['status']);
        });
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count(), 'the row is still there');
        $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP));
    }

    public function test_a_stamp_that_is_not_a_date_is_no_stamp(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();

        foreach (['', 'yesterday', '2026-11-26', '2026-11-26T10:00:00Z', '2026-02-31 10:00:00'] as $text) {
            $this->withStamp($text, function () use ($text) {
                $this->assertNull(RetireWeekSettings::deployedAt(), "[{$text}]");
                $this->assertSame('refused', RetireWeekSettings::run(true, $this->cleanModulesPath())['status'], "[{$text}]");
            });
        }
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count());
    }

    public function test_the_stamp_decides_which_marks_count(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();   // five minutes ago

        $this->withStamp(now('UTC')->subDay()->format('Y-m-d H:i:s'), function () {
            $this->assertSame([], RetireWeekSettings::missingMarks(), 'a mark after the deploy counts');
            $this->assertSame('dry', RetireWeekSettings::run(false, $this->cleanModulesPath())['status']);
        });
        $this->withStamp(now('UTC')->subMinute()->format('Y-m-d H:i:s'), function () {
            $this->assertSame(RetireWeekSettings::FREEZE_MARKS, RetireWeekSettings::missingMarks(), 'a mark from before the deploy does not');
            $this->assertSame('refused', RetireWeekSettings::run(true, $this->cleanModulesPath())['status']);
        });
    }

    public function test_the_move_forgets_both_cache_slots_of_the_keys(): void
    {
        $this->setting('week_start', 'saturday');
        $this->marks();
        $slot = \App\Services\SettingsService::settingCacheKey('week_start');
        \Illuminate\Support\Facades\Cache::forever($slot, 'saturday');
        \Illuminate\Support\Facades\Cache::forever('week_start', 'saturday');

        $this->assertSame('moved', $this->retire(true)['status']);

        $this->assertFalse(\Illuminate\Support\Facades\Cache::has($slot), 'the namespaced slot is gone');
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has('week_start'), 'the bare slot is gone');
    }
    public function test_an_old_single_week_freeze_done_at_row_is_not_a_mark(): void
    {
        $this->setting('week_start', 'saturday');
        $this->setting('week_freeze_done_at', '2026-11-26 00:00:00');

        $this->assertSame('refused', $this->retire(true)['status']);
    }
    public function test_an_empty_freeze_mark_is_no_mark_and_a_dry_run_writes_nothing(): void
    {
        $this->setting('week_start', 'saturday');
        foreach (RetireWeekSettings::FREEZE_MARKS as $m) {
            $this->setting($m, '  ');
        }
        $this->assertSame('refused', $this->retire(true)['status']);

        $this->marks();
        $this->assertSame(['status' => 'dry', 'rows' => 1], $this->retire(false));
        $this->assertSame(1, DB::table('settings')->where('key', 'week_start')->count());
        $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP));
    }

    public function test_a_second_run_finds_nothing_and_does_not_double_the_backup(): void
    {
        $this->setting('week_start', 'saturday');
        $this->migrate();
        $this->assertSame('nothing', $this->retire(true)['status']);
        $this->assertSame(1, DB::table(LegacyWeekSetting::BACKUP)->where('name', 'week_start')->count());
    }

    public function test_a_server_the_retiring_has_not_reached_reads_its_live_rows(): void
    {
        $this->setting('week_start', 'saturday');
        $this->setting('week_end', 'Friday');

        $this->assertSame(['start' => 'SATURDAY', 'end' => 'FRIDAY', 'source' => 'settings'], LegacyWeekSetting::read());
    }

    public function test_after_the_retiring_the_backup_gives_the_same_answer_to_the_letter(): void
    {
        $this->setting('week_start', 'Saturday');
        $this->setting('week_end', 'friday');
        $before = LegacyWeekSetting::read();

        $this->migrate();

        $this->assertSame(0, DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->count(), 'the live rows are gone');
        $after = LegacyWeekSetting::read();
        $this->assertSame('backup', $after['source']);
        $this->assertSame(['start' => $before['start'], 'end' => $before['end']], ['start' => $after['start'], 'end' => $after['end']]);
        $this->assertSame('Saturday', DB::table(LegacyWeekSetting::BACKUP)->where('name', 'week_start')->value('value'), 'the backup keeps the value verbatim');
    }

    public function test_a_row_that_lived_in_configs_is_found_and_settings_wins_over_it(): void
    {
        DB::table('configs')->insert(['name' => 'week_start', 'value' => 'THURSDAY', 'created_at' => now(), 'updated_at' => now()]);
        $this->migrate();
        $this->assertSame(['start' => 'THURSDAY', 'source' => 'backup'], array_intersect_key(LegacyWeekSetting::read(), ['start' => 1, 'source' => 1]));

        DB::table(LegacyWeekSetting::BACKUP)->insert(['source' => 'settings', 'name' => 'week_start', 'value' => 'tuesday', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('TUESDAY', LegacyWeekSetting::read()['start'], 'settings before configs');
    }

    public function test_a_server_that_never_set_it_gets_the_old_default_monday_to_sunday(): void
    {
        $this->assertSame(['start' => 'MONDAY', 'end' => 'SUNDAY', 'source' => 'default'], LegacyWeekSetting::read());

        $this->setting('week_start', 'not a day');
        $this->assertSame('default', LegacyWeekSetting::read()['source'], 'a value that is not a day name is not a value');
    }
}
