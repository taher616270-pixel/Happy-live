<?php

namespace Tests\Feature\Admin;

use App\Support\LegacyWeekSetting;
use App\Support\RetireWeekSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The one reader of the week a server had before it became Sunday to Saturday: the live row, else the backup RetireWeekSettings made
 * (value kept verbatim, settings before configs), else the old default Monday to Sunday. The retiring waits for ONE thing: the migration that freezes
 * the open week (RetireWeekSettings::FREEZE_MIGRATION) recorded as run; the two freeze commands and their marks are gone from the condition.
 */
class LegacyWeekSettingTest extends TestCase
{
    private bool $freezeWasRecorded = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeWasRecorded = RetireWeekSettings::freezeRan();
        $this->wipe();
        $this->freezeRecorded(true);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->freezeRecorded($this->freezeWasRecorded);
        // only the folders this test made: a glob of retire-week-* removed the folders of another run on the same machine
        foreach ($this->ownDirs as $d) {
            if (file_exists($d)) {
                $this->rmTree($d);
            }
        }
        $this->ownDirs = [];
        parent::tearDown();
    }

    /** @var list<string> */
    private array $ownDirs = [];

    private function ownDir(string $kind): string
    {
        $dir = sys_get_temp_dir() . '/retire-week-' . $kind . '-' . bin2hex(random_bytes(8));
        $this->ownDirs[] = $dir;

        return $dir;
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
        DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->delete();
        DB::table('configs')->whereIn('name', ['week_start', 'week_end'])->delete();
        if (Schema::hasTable(LegacyWeekSetting::BACKUP)) {
            Schema::drop(LegacyWeekSetting::BACKUP);
        }
        Cache::flush();
    }

    /** the freeze migration is on the `migrations` table, or it is not (a server that has not run it) */
    private function freezeRecorded(bool $recorded): void
    {
        $row = DB::table('migrations')->where('migration', RetireWeekSettings::FREEZE_MIGRATION);
        if (! $recorded) {
            $row->delete();
        } elseif (! $row->exists()) {
            DB::table('migrations')->insert(['migration' => RetireWeekSettings::FREEZE_MIGRATION, 'batch' => (int) DB::table('migrations')->max('batch') + 1]);
        }
    }

    private function migrate(): void
    {
        $this->assertSame('moved', $this->retire(true)['status']);
    }

    private string $cleanModules = '';

    /** the retiring, looked at a modules folder that no feature reads the setting from (the real tree still has Ranking, RankingReward, AgencyApp) */
    private function retire(bool $apply, ?string $modules = null): array
    {
        if ($this->cleanModules === '') {
            $this->cleanModules = $this->ownDir('clean');
            mkdir($this->cleanModules . '/Ranking/Services', 0777, true);
            file_put_contents($this->cleanModules . '/Ranking/Services/X.php', "<?php\n// reads nothing\n");
        }

        return RetireWeekSettings::run($apply, $modules ?? $this->cleanModules);
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_before_the_freeze_migration_ran_nothing_moves_not_even_on_apply(): void
    {
        $this->freezeRecorded(false);
        $this->setting('week_start', 'saturday');
        $this->setting('week_end', 'friday');
        DB::table('configs')->insert(['name' => 'week_start', 'value' => 'THURSDAY', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('refused', $this->retire(true)['status']);
        $this->assertSame('refused', $this->retire(false)['status']);
        $this->assertTrue($this->retire(true)['migration'], 'the answer names the reason');

        $this->assertSame(2, DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->count(), 'the settings rows are still there');
        $this->assertSame(1, DB::table('configs')->where('name', 'week_start')->count(), 'the configs row is still there');
        $this->assertFalse(Schema::hasTable(LegacyWeekSetting::BACKUP), 'no backup table was even made');
    }

    public function test_the_freeze_migration_alone_lets_it_run_with_no_freeze_mark_anywhere(): void
    {
        $this->setting('week_start', 'saturday');
        DB::table('settings')->where('key', 'week_freeze_done_at.ranking')->delete();

        $this->assertSame(['status' => 'dry', 'rows' => 1], $this->retire(false));
        $this->assertSame('moved', $this->retire(true)['status']);
        $this->assertSame(0, DB::table('settings')->where('key', 'week_start')->count());
    }

    public function test_a_feature_that_still_reads_the_setting_stops_the_retiring_with_the_migration_run(): void
    {
        $this->setting('week_start', 'saturday');
        $dirty = $this->ownDir('dirty');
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
        $readers = RetireWeekSettings::featuresStillReading();
        $this->setting('week_start', 'saturday');

        $result = RetireWeekSettings::run(true);

        $this->assertSame($readers === [] ? 'moved' : 'refused', $result['status']);
        $this->assertSame($readers === [] ? 0 : 1, DB::table('settings')->where('key', 'week_start')->count());
    }

    public function test_the_backup_is_read_first_so_a_row_planted_after_it_changes_nothing(): void
    {
        $this->setting('week_start', 'saturday');
        $this->assertSame('moved', $this->retire(true)['status']);

        $this->setting('week_start', 'wednesday');
        $read = LegacyWeekSetting::read();

        $this->assertSame('SATURDAY', $read['start'], 'the answer is the backup, not the row planted later');
        $this->assertSame('backup', $read['source']);
    }

    public function test_a_second_copy_is_refused_when_the_backup_already_has_rows_and_new_rows_were_planted(): void
    {
        $this->setting('week_start', 'saturday');
        $this->assertSame('moved', $this->retire(true)['status']);

        $this->setting('week_start', 'wednesday');
        $this->setting('week_end', 'tuesday');

        $this->assertSame('refused', $this->retire(true)['status']);
        $this->assertSame('refused', $this->retire(false)['status']);
        $this->assertSame(2, DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->count(), 'nothing was moved or deleted');
        $this->assertSame(1, DB::table(LegacyWeekSetting::BACKUP)->count(), 'the backup is as it was');
    }

    public function test_the_move_forgets_both_cache_slots_of_the_keys(): void
    {
        $this->setting('week_start', 'saturday');
        $slot = \App\Services\SettingsService::settingCacheKey('week_start');
        \Illuminate\Support\Facades\Cache::forever($slot, 'saturday');
        \Illuminate\Support\Facades\Cache::forever('week_start', 'saturday');

        $this->assertSame('moved', $this->retire(true)['status']);

        $this->assertFalse(\Illuminate\Support\Facades\Cache::has($slot), 'the namespaced slot is gone');
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has('week_start'), 'the bare slot is gone');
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
