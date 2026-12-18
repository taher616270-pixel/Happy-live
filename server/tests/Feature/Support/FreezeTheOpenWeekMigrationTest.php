<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Boundaries;
use App\Support\LegacyWeekSetting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The upgrade freezes the week that is open when the fixed Sunday week ships (a server whose old week started on Saturday), once, by
 * itself; running it again changes nothing; a server whose week was Sunday, or has no old week stored, or whose old week is over, gets nothing.
 */
class FreezeTheOpenWeekMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'database/migrations/2026_12_03_100000_freeze_the_open_week_once_for_the_fixed_sunday_week.php';

    private const KEYS = ['week_start', 'week_end', 'week_cutover', 'target_week_open_start', 'target_week_cutover', 'ranking_legacy_week'];

    protected function setUp(): void
    {
        parent::setUp();
        if (Schema::hasTable(LegacyWeekSetting::BACKUP) && DB::table(LegacyWeekSetting::BACKUP)->count() > 0) {
            $this->markTestSkipped('this database holds the backup of the retired week settings: the old week is read from it');
        }
        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        Boundaries::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-02 21:30:00', 'UTC')); // Wednesday
    }

    private bool $madeTheClosesTable = false;

    protected function tearDown(): void
    {
        if ($this->madeTheClosesTable) {
            DB::rollBack(); // first: a DROP commits whatever the test wrote
            Schema::dropIfExists('target_earning_window_closes');
        }
        Carbon::setTestNow();
        Boundaries::flush();
        parent::tearDown();
    }

    private function set(string $key, string $value): void
    {
        DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    private function stored(): ?array
    {
        $rows = DB::table('settings')->where('key', 'week_cutover')->pluck('value');
        $this->assertLessThanOrEqual(1, $rows->count(), 'one row at most');

        return $rows->isEmpty() ? null : json_decode((string) $rows->first(), true);
    }

    public function test_a_saturday_server_gets_its_open_week_frozen_and_a_second_run_changes_nothing(): void
    {
        $this->set('week_start', 'saturday');
        $this->set('week_end', 'friday');

        $this->migration()->up();
        $first = $this->stored();
        $this->migration()->up();
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00', 'UTC')); // a week later: still the first answer
        $this->migration()->up();

        $this->assertSame(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12'], $first);
        $this->assertSame($first, $this->stored());
        $this->assertSame(1, DB::table('settings')->where('key', 'week_cutover')->count());
    }

    public function test_a_cache_that_throws_does_not_fail_the_migration_after_it_wrote_its_row(): void
    {
        $this->set('week_start', 'saturday');
        $this->set('week_end', 'friday');
        Cache::shouldReceive('forget')->andThrow(new \RuntimeException('cache is down'));

        $this->migration()->up();

        $this->assertNotNull($this->stored(), 'the row is written and up() ends without an exception');

        $this->migration()->down();
        $this->assertNull($this->stored(), 'down() takes it out with the cache down too');
    }

    public function test_the_ranking_and_the_targets_then_read_the_same_week(): void
    {
        $this->set('week_start', 'saturday');
        $this->set('week_end', 'friday');
        $this->migration()->up();
        Boundaries::flush();

        $this->assertSame(
            ['2026-11-28 00:00:00', '2026-12-05 00:00:00'],
            [Boundaries::range('week')[0]->copy()->utc()->format('Y-m-d H:i:s'), Boundaries::range('week')[1]->copy()->utc()->format('Y-m-d H:i:s')]
        );
    }

    public function test_a_sunday_server_a_server_with_no_old_week_and_a_week_that_is_over_get_nothing(): void
    {
        // Sunday
        $this->set('week_start', 'sunday');
        $this->set('week_end', 'saturday');
        $this->migration()->up();
        $this->assertNull($this->stored());

        // nothing stored anywhere
        DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->delete();
        $this->migration()->up();
        $this->assertNull($this->stored());

        // an old freeze (target_week_*) whose Sunday weeks have already started: its week is history
        $this->set('week_start', 'saturday');
        $this->set('target_week_open_start', '2026-11-14');
        $this->set('target_week_cutover', '2026-11-22');
        $this->migration()->up();
        $this->assertNull($this->stored());
    }

    /**
     * The table belongs to a feature: on the base alone the test makes it. A CREATE TABLE commits the open transaction, so it is made outside of one, before
     * the test writes a row: made later, the frozen week stayed in the database and moved the weeks of every class that ran after this one.
     */
    private function haveTheClosesTable(): void
    {
        if (! Schema::hasTable('target_earning_window_closes')) {
            DB::rollBack();
            Schema::create('target_earning_window_closes', function ($table) {
                $table->id();
                $table->string('period_type', 20);
                $table->date('window_start');
                $table->date('window_end')->nullable();
                $table->string('status', 20)->default('closed');
                $table->timestamps();
            });
            $this->madeTheClosesTable = true;
            DB::beginTransaction();
            DB::table('settings')->whereIn('key', self::KEYS)->delete();
        }
    }

    /** a weekly window closed for the target, on a server that is Saturday-weeked */
    private function closeAWeeklyWindow(string $start, string $end): int
    {
        return (int) DB::table('target_earning_window_closes')->insertGetId(['period_type' => 'weekly', 'window_start' => $start, 'window_end' => $end, 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_server_that_already_closed_a_sunday_week_gets_no_cutover(): void
    {
        $this->haveTheClosesTable();
        $this->set('week_start', 'saturday');
        $this->set('week_end', 'friday');
        $id = $this->closeAWeeklyWindow('2026-11-28', '2026-11-28'); // starts exactly on old_start

        try {
            $this->migration()->up();
            $this->assertNull($this->stored());

            // without that row, the same server is frozen as before
            DB::table('target_earning_window_closes')->where('id', $id)->delete();
            $this->migration()->up();
            $this->assertSame('2026-11-28', $this->stored()['old_start']);
        } finally {
            DB::table('target_earning_window_closes')->where('id', $id)->delete();
        }
    }

    public function test_a_window_that_closed_before_the_old_week_or_is_not_weekly_or_not_closed_does_not_stop_the_cutover(): void
    {
        $this->haveTheClosesTable();
        $this->set('week_start', 'saturday');
        $this->set('week_end', 'friday');
        $id = $this->closeAWeeklyWindow('2026-11-21', '2026-11-27');
        DB::table('target_earning_window_closes')->insert([
            ['period_type' => 'monthly', 'window_start' => '2026-12-01', 'window_end' => '2026-12-31', 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()],
            ['period_type' => 'weekly', 'window_start' => '2026-11-29', 'window_end' => '2026-12-05', 'status' => 'running', 'created_at' => now(), 'updated_at' => now()],
        ]);

        try {
            $this->migration()->up();
            $this->assertSame('2026-11-28', $this->stored()['old_start']);
        } finally {
            DB::table('target_earning_window_closes')->where('window_start', '>=', '2026-11-21')->delete();
        }
    }

    public function test_a_server_with_no_stored_week_is_a_fresh_install_and_counts_sunday_weeks_from_the_first_day(): void
    {
        // no week_start, no week_end, no freeze: LegacyWeekSetting answers its old default (Monday, source "default"), which is NOT an open week
        $this->assertSame('default', LegacyWeekSetting::read()['source']);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertNull($this->stored(), 'nothing is written: no cutover');
        Boundaries::flush();
        $this->assertNull(Boundaries::cutover());
        $this->assertSame(
            ['2026-11-29 00:00:00', '2026-12-06 00:00:00'],
            [Boundaries::range('week')[0]->copy()->utc()->format('Y-m-d H:i:s'), Boundaries::range('week')[1]->copy()->utc()->format('Y-m-d H:i:s')],
            'the week of Wednesday 12-02 is Sunday 11-29 to Saturday 12-05, not a Monday week'
        );
    }
    public function test_a_freeze_the_old_commands_made_is_honoured_while_its_week_is_open(): void
    {
        $this->set('target_week_open_start', '2026-11-28');
        $this->set('target_week_cutover', '2026-12-06');
        $this->set('week_start', 'saturday');

        $this->migration()->up();

        $this->assertSame(['old_start' => '2026-11-28', 'old_end' => '2026-12-05', 'first_start' => '2026-12-06', 'first_end' => '2026-12-12'], $this->stored());
    }

    public function test_a_cutover_that_is_there_is_never_touched(): void
    {
        $this->set('week_start', 'saturday');
        $this->set('week_cutover', json_encode(['old_start' => '2026-11-21', 'old_end' => '2026-11-27', 'first_start' => '2026-11-28', 'first_end' => '2026-12-05']));

        $this->migration()->up();

        $this->assertSame('2026-11-21', $this->stored()['old_start']);
    }

    public function test_down_takes_the_row_out_and_up_can_write_it_again(): void
    {
        $this->set('week_start', 'saturday');
        $this->migration()->up();
        $this->assertNotNull($this->stored());

        $this->migration()->down();
        $this->assertNull($this->stored());
        $this->migration()->up();
        $this->assertNotNull($this->stored());
    }
}
