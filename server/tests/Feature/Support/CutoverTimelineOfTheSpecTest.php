<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The one timeline of the cutover: a server whose week started on Saturday, upgraded on Thursday
 * 2026-12-03. The open week 11-28 .. 12-04 closes on the Friday; the first new week runs Saturday 12-05 to Saturday 12-12 (8
 * days); then Sunday weeks. Every day from 11-21 to 12-19 is in exactly one period, to the second.
 */
final class CutoverTimelineOfTheSpecTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'database/migrations/2026_12_03_100000_freeze_the_open_week_once_for_the_fixed_sunday_week.php';

    /** from, to (both whole days, inclusive) */
    private const PERIODS = [
        ['2026-11-21', '2026-11-27'],
        ['2026-11-28', '2026-12-04'],
        ['2026-12-05', '2026-12-12'],
        ['2026-12-13', '2026-12-19'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->whereIn('key', ['week_start', 'week_end', Boundaries::CUTOVER_KEY])->delete();
        Boundaries::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Boundaries::flush();
        parent::tearDown();
    }

    private function upgradeOn(string $at, string $weekStart): void
    {
        DB::table('settings')->insert(['key' => 'week_start', 'value' => $weekStart, 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow(Carbon::parse($at, 'UTC'));
        (require base_path(self::MIGRATION))->up();
        Boundaries::flush();
    }

    /** @return array{0: string, 1: string} the two ends of the week of a day, as GMT text with the microseconds */
    private function week(string $day): array
    {
        [$from, $to] = Boundaries::window(Boundaries::WEEK, Carbon::parse($day, 'UTC'));

        return [$from->copy()->utc()->format('Y-m-d H:i:s.u'), $to->copy()->utc()->format('Y-m-d H:i:s.u')];
    }

    public function test_the_upgrade_of_a_saturday_server_on_the_thursday_writes_the_plan_of_the_spec(): void
    {
        $this->upgradeOn('2026-12-03 12:00:00', 'saturday');

        $row = json_decode((string) DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->value('value'), true);

        $this->assertSame(['old_start' => '2026-11-28', 'old_end' => '2026-12-04', 'first_start' => '2026-12-05', 'first_end' => '2026-12-12'], $row);
    }

    public function test_every_day_is_in_the_period_of_the_spec_to_the_second(): void
    {
        $this->upgradeOn('2026-12-03 12:00:00', 'saturday');

        foreach (self::PERIODS as [$from, $to]) {
            $expected = [$from . ' 00:00:00.000000', $to . ' 23:59:59.999999'];
            for ($day = Carbon::parse($from, 'UTC'); $day->lte(Carbon::parse($to, 'UTC')); $day = $day->copy()->addDay()) {
                $this->assertSame($expected, $this->week($day->format('Y-m-d')), "the week of {$day->format('Y-m-d')}");
            }
        }
    }

    public function test_the_last_second_of_a_period_and_the_first_of_the_next_are_in_two_periods(): void
    {
        $this->upgradeOn('2026-12-03 12:00:00', 'saturday');

        $this->assertSame('2026-11-27 23:59:59.999999', $this->week('2026-11-27')[1]);
        $this->assertSame('2026-11-28 00:00:00.000000', $this->week('2026-11-28')[0]);
        $this->assertSame('2026-12-04 23:59:59.999999', $this->week('2026-12-04')[1]);
        $this->assertSame('2026-12-05 00:00:00.000000', $this->week('2026-12-05')[0]);
        $this->assertSame('2026-12-12 23:59:59.999999', $this->week('2026-12-12')[1], 'the first new week is 8 days, to the second Saturday');
        $this->assertSame('2026-12-13 00:00:00.000000', $this->week('2026-12-13')[0]);
        $first = Carbon::parse('2026-12-05', 'UTC');
        $this->assertSame(8, (int) $first->diffInDays(Carbon::parse('2026-12-13', 'UTC')), 'eight days');
    }

    public function test_no_day_is_in_two_periods_and_none_is_left_out_from_the_21st_of_november_to_the_19th_of_december(): void
    {
        $this->upgradeOn('2026-12-03 12:00:00', 'saturday');

        $periods = [];
        for ($day = Carbon::parse('2026-11-21', 'UTC'); $day->lte(Carbon::parse('2026-12-19', 'UTC')); $day = $day->copy()->addDay()) {
            $periods[implode('|', $this->week($day->format('Y-m-d')))][] = $day->format('Y-m-d');
        }

        $this->assertCount(4, $periods, 'four periods in the whole stretch');
        $covered = array_merge(...array_values($periods));
        $this->assertSame(array_values(array_unique($covered)), $covered, 'no day twice');
        $this->assertCount(29, $covered, '29 days, none left out');
    }

    public function test_a_server_whose_week_was_sunday_gets_no_cutover_and_plain_sunday_weeks(): void
    {
        $this->upgradeOn('2026-12-03 12:00:00', 'sunday');

        $this->assertNull(DB::table('settings')->where('key', Boundaries::CUTOVER_KEY)->value('value'));
        $this->assertSame(['2026-11-29 00:00:00.000000', '2026-12-05 23:59:59.999999'], $this->week('2026-12-01'));
        $this->assertSame(['2026-12-06 00:00:00.000000', '2026-12-12 23:59:59.999999'], $this->week('2026-12-06'));
    }
}
