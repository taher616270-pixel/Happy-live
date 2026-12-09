<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\RoomTarget\Domain\Services\RoomTargetService;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The four target windows (daily / weekly / 15 days / monthly), which the room
 * target shipped first and the agency target now runs on too.
 *
 * The owner's condition on reusing them was explicit — "لازم تشتغل بنظام عالمي
 * معروف علشان ما نتلخبطش ويحصل مشاكل" — so what is guarded here is that a
 * period is a CALENDAR window and not "N days from whenever this row was
 * created", and that there is exactly ONE implementation of that answer:
 * Modules\AgencyApp\Support\TargetPeriod. RoomTargetService::periodBounds() and
 * AgencyTargetPeriod::bounds() are both asserted to return the same instants
 * as the shared class, so the two features cannot drift.
 *
 * Covered per period, as asked: the first instant, the last instant, the
 * rollover into the next window, and the exact boundary second.
 */
class AgencyTargetPeriodWindowsTest extends RegressionTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Boundaries::flush();

        parent::tearDown();
    }

    /** a server whose old week was not Sunday to Saturday: the `week_cutover` the upgrade writes once (App\Support\Boundaries); null = none */
    private function setLegacyWeek(?array $plan): void
    {
        DB::table('settings')->whereIn('key', [Boundaries::CUTOVER_KEY, 'week_start', 'week_end'])->delete();
        if ($plan !== null) {
            DB::table('settings')->insert(['key' => Boundaries::CUTOVER_KEY, 'value' => json_encode($plan), 'created_at' => now(), 'updated_at' => now()]);
        }
        Boundaries::flush();
    }

    private function setAgencyPeriod(?string $type): void
    {
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();

        if ($type !== null) {
            DB::table('settings')->insert([
                'key' => AgencyTargetPeriod::SETTING_KEY,
                'value' => $type,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // BOTH slots. This fixture writes the row with DB::table, so it never
        // reaches SettingObserver, and the period is read from the namespaced
        // slot since #154 closed the cache spoof on it - forgetting only the
        // bare name left the previous period's answer standing and the second
        // window in this test scored against it.
        \App\Helpers\Common::forgetSettingCaches(AgencyTargetPeriod::SETTING_KEY);
    }

    /** @return array{0: string, 1: string} the window as 'Y-m-d H:i:s' strings */
    private function window(string $type, string $at): array
    {
        [$start, $end] = TargetPeriod::bounds($type, Carbon::parse($at));

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    }

    // ---------------------------------------------------------------- daily

    public function test_daily_window_is_the_calendar_day_from_first_second_to_last(): void
    {
        $this->assertSame(
            ['2026-09-06 00:00:00', '2026-09-06 23:59:59'],
            $this->window(TargetPeriod::DAILY, '2026-09-06 13:41:07')
        );
    }

    public function test_daily_window_first_and_last_second_land_in_the_same_window_and_the_next_second_does_not(): void
    {
        $first = $this->window(TargetPeriod::DAILY, '2026-09-06 00:00:00');
        $last = $this->window(TargetPeriod::DAILY, '2026-09-06 23:59:59');
        $rollover = $this->window(TargetPeriod::DAILY, '2026-09-07 00:00:00');

        $this->assertSame($first, $last, 'The first and last second of a day must resolve to one window.');
        $this->assertNotSame($first, $rollover, 'Midnight must open a new daily window.');
        $this->assertSame(['2026-09-07 00:00:00', '2026-09-07 23:59:59'], $rollover);
    }

    // --------------------------------------------------------------- weekly

    public function test_the_week_is_sunday_to_saturday(): void
    {
        $this->setLegacyWeek(null);

        // 2026-09-06 is a Sunday: it opens the week.
        $this->assertSame(
            ['2026-09-06 00:00:00', '2026-09-12 23:59:59'],
            $this->window(TargetPeriod::WEEKLY, '2026-09-06 13:41:07')
        );
        $this->assertSame(
            ['2026-09-06 00:00:00', '2026-09-12 23:59:59'],
            $this->window(TargetPeriod::WEEKLY, '2026-09-12 23:59:59'),
            'Saturday night is still that week'
        );
    }

    public function test_no_setting_moves_the_week_any_more(): void
    {
        $this->setLegacyWeek(null);
        foreach (['week_start' => 'SATURDAY', 'week_end' => 'FRIDAY'] as $key => $value) {
            DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }

        $this->assertSame(
            ['2026-09-06 00:00:00', '2026-09-12 23:59:59'],
            $this->window(TargetPeriod::WEEKLY, '2026-09-06 13:41:07'),
            'a stale week_start row changes nothing: the week starts on Sunday for everybody'
        );
    }

    public function test_weekly_window_crosses_the_month_boundary_without_splitting(): void
    {
        $this->setLegacyWeek(null);

        // Sunday 30 August .. Saturday 5 September: the last days of August and the first of September are one week.
        $this->assertSame(
            $this->window(TargetPeriod::WEEKLY, '2026-08-31 09:00:00'),
            $this->window(TargetPeriod::WEEKLY, '2026-09-01 09:00:00'),
            'A week that straddles a month end is still one window — a month is not a week boundary.'
        );
    }

    public function test_weekly_rollover_is_the_second_after_the_week_ends(): void
    {
        $this->setLegacyWeek(null);

        $closing = $this->window(TargetPeriod::WEEKLY, '2026-09-05 23:59:59');
        $opening = $this->window(TargetPeriod::WEEKLY, '2026-09-06 00:00:00');

        $this->assertSame(['2026-08-30 00:00:00', '2026-09-05 23:59:59'], $closing);
        $this->assertSame(['2026-09-06 00:00:00', '2026-09-12 23:59:59'], $opening);
    }

    // The week that is open the day the fixed Sunday week ships (App\Support\Boundaries, the `week_cutover` setting the upgrade writes once): the old week
    // ends on its own old edge (a row is keyed by its window start, so nobody's number moves), and the days between that edge and the next Sunday are in
    // the FIRST new week, which ends on the first Saturday that makes it 7 days or more. No day is paid twice or lost, and no week is a one-day week.

    public function test_a_monday_server_the_old_week_ends_on_its_own_edge_and_the_first_new_week_takes_the_days_up_to_a_saturday(): void
    {
        $this->setLegacyWeek(Boundaries::cutoverFrom(Carbon::parse('2026-08-31', 'UTC'), Carbon::parse('2026-09-06', 'UTC')));

        $old = ['2026-08-31 00:00:00', '2026-09-06 23:59:59'];
        foreach (['2026-08-31 00:00:00', '2026-09-02 10:00:00', '2026-09-06 23:59:59'] as $at) {
            $this->assertSame($old, $this->window(TargetPeriod::WEEKLY, $at), $at);
        }
        $first = ['2026-09-07 00:00:00', '2026-09-19 23:59:59'];   // Monday .. the Saturday that makes it 7 days or more
        foreach (['2026-09-07 00:00:00', '2026-09-13 10:00:00', '2026-09-19 23:59:59'] as $at) {
            $this->assertSame($first, $this->window(TargetPeriod::WEEKLY, $at), $at);
        }
        $this->assertSame(['2026-09-20 00:00:00', '2026-09-26 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-09-20 00:00:00'), 'then the Sunday weeks');
        // the week before the old one keeps its real 7 days (the old schedule may not have paid it before the upgrade): Monday 08-24 .. Sunday 08-30
        $this->assertSame(['2026-08-24 00:00:00', '2026-08-30 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-08-27 09:00:00'));
        $this->assertSame(['2026-08-24 00:00:00', '2026-08-30 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-08-30 09:00:00'));
        $this->assertSame(['2026-08-16 00:00:00', '2026-08-22 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-08-20 09:00:00'), 'a Sunday week that does not reach it is whole');
        $this->assertSame(['2026-08-23 00:00:00', '2026-08-23 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-08-23 09:00:00'), 'the Sunday week that would run into it stops where it starts');
    }

    public function test_a_saturday_server_the_first_new_week_is_eight_days(): void
    {
        // Nuo: the old week is Saturday 11-28 .. Friday 12-04 (what the upgrade writes on 12-03)
        $this->setLegacyWeek(Boundaries::planCutover(Carbon::parse('2026-12-03 10:00:00', 'UTC'), Carbon::SATURDAY));

        $old = ['2026-11-28 00:00:00', '2026-12-04 23:59:59'];
        $this->assertSame($old, $this->window(TargetPeriod::WEEKLY, '2026-11-28 00:00:00'));
        $this->assertSame($old, $this->window(TargetPeriod::WEEKLY, '2026-12-03 10:00:00'));
        $this->assertSame($old, $this->window(TargetPeriod::WEEKLY, '2026-12-04 23:59:59'));
        $first = ['2026-12-05 00:00:00', '2026-12-12 23:59:59'];   // 8 days, paid once
        $this->assertSame($first, $this->window(TargetPeriod::WEEKLY, '2026-12-05 00:00:00'));
        $this->assertSame($first, $this->window(TargetPeriod::WEEKLY, '2026-12-12 23:59:59'));
        $this->assertSame(['2026-12-13 00:00:00', '2026-12-19 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-12-13 00:00:00'));
    }

    public function test_across_the_switch_every_day_is_in_exactly_one_window_with_no_gap_and_no_overlap(): void
    {
        $plans = [
            'monday' => Boundaries::cutoverFrom(Carbon::parse('2026-08-31', 'UTC'), Carbon::parse('2026-09-06', 'UTC')),
            'saturday' => Boundaries::cutoverFrom(Carbon::parse('2026-11-28', 'UTC'), Carbon::parse('2026-12-04', 'UTC')),
        ];
        foreach ($plans as $name => $plan) {
            $this->setLegacyWeek($plan);

            $windows = [];
            for ($day = Carbon::parse($plan['old_start'], 'UTC')->subDays(20); $day->lt(Carbon::parse($plan['first_end'], 'UTC')->addDays(30)); $day->addDay()) {
                [$from, $to] = TargetPeriod::bounds(TargetPeriod::WEEKLY, $day->copy()->setTime(13, 0));
                $this->assertTrue($from->lte($day->copy()->setTime(13, 0)) && $to->gte($day->copy()->setTime(13, 0)), "{$name}: " . $day->toDateString() . ' lies inside its own window');
                $windows[$from->format('Y-m-d H:i:s') . ' .. ' . $to->format('Y-m-d H:i:s')] = [$from, $to];
            }

            $ordered = array_values($windows);
            for ($i = 1; $i < count($ordered); $i++) {
                $this->assertSame(
                    $ordered[$i - 1][1]->copy()->addSecond()->format('Y-m-d H:i:s'),
                    $ordered[$i][0]->format('Y-m-d H:i:s'),
                    "{$name}: each window opens the second the one before it closes: a gap loses days, an overlap counts them twice"
                );
            }
        }
    }

    public function test_a_row_keyed_by_the_old_window_start_is_the_one_row_of_every_day_of_the_old_week(): void
    {
        $this->setLegacyWeek(Boundaries::cutoverFrom(Carbon::parse('2026-11-28', 'UTC'), Carbon::parse('2026-12-04', 'UTC')));

        // user_target_earnings is keyed (user, period_type, period_start): every day of the old week resolves to the SAME start
        $starts = [];
        foreach (['2026-11-28', '2026-11-30', '2026-12-02', '2026-12-04'] as $day) {
            $starts[] = TargetPeriod::bounds(TargetPeriod::WEEKLY, Carbon::parse($day . ' 12:00:00', 'UTC'))[0]->toDateString();
        }
        $this->assertSame(array_fill(0, 4, '2026-11-28'), $starts);
    }

    public function test_the_keys_of_the_retired_freeze_move_nothing_and_a_paid_window_is_not_reached_into(): void
    {
        $this->setLegacyWeek(null);
        foreach (['target_week_legacy_start' => 'saturday', 'target_week_open_start' => '2026-11-28', 'target_week_cutover' => '2026-12-06', 'target_week_host_level_open_start' => '2026-11-23'] as $key => $value) {
            DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        DB::table('target_earning_window_closes')->insert(['period_type' => TargetPeriod::WEEKLY, 'window_start' => '2026-11-21', 'window_end' => '2026-11-27', 'status' => 'closed', 'runs' => 1, 'started_at' => now(), 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        // the old keys move nothing; the only things that move a week are `week_cutover` and what was already paid (the ledger of closed windows)
        $this->assertSame(['2026-11-28 00:00:00', '2026-11-28 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-11-28 10:00:00'), 'the Sunday week of 11-28 starts after the paid window 11-21..11-27');
        $this->assertSame(['2026-11-29 00:00:00', '2026-12-05 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-12-01 10:00:00'));
    }

    public function test_a_server_whose_week_already_started_on_sunday_has_nothing_frozen(): void
    {
        $this->setLegacyWeek(null);

        $this->assertSame(['2026-09-06 00:00:00', '2026-09-12 23:59:59'], $this->window(TargetPeriod::WEEKLY, '2026-09-08 00:00:00'));
    }

    public function test_the_target_the_host_level_and_the_boundaries_take_the_same_week_on_a_server_whose_week_was_saturday(): void
    {
        // the XD report: the target and the ranking started the week on two different days. The target, the host level and the ranking read the one
        // `week_cutover`, so on a server whose week was Saturday to Friday they cannot differ (the ranking's own side is pinned in its feature).
        $this->setLegacyWeek(Boundaries::planCutover(Carbon::parse('2026-12-03 10:00:00', 'UTC'), Carbon::SATURDAY));

        foreach (['2026-11-28 09:00:00', '2026-12-01 09:00:00', '2026-12-04 23:59:59', '2026-12-05 00:00:00', '2026-12-09 09:00:00', '2026-12-13 00:00:00'] as $at) {
            $moment = Carbon::parse($at, 'UTC');
            [$start, $end] = Boundaries::window(Boundaries::WEEK, $moment);
            foreach ([TargetPeriod::bounds(TargetPeriod::WEEKLY, $moment), \Modules\HostLevel\Entities\HostLevelWinner::weeklyWindow($moment)] as [$from, $to]) {
                $this->assertSame($start->format('Y-m-d H:i:s'), $from->format('Y-m-d H:i:s'), "the week of {$at} starts on one day");
                $this->assertSame($end->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s'), "the week of {$at} ends on one day");
            }
        }
    }


    // --------------------------------------------------------- fifteen days

    public function test_fifteen_day_windows_are_the_two_fixed_halves_of_the_calendar_month(): void
    {
        $this->assertSame(
            ['2026-09-01 00:00:00', '2026-09-15 23:59:59'],
            $this->window(TargetPeriod::FIFTEEN_DAYS, '2026-09-07 10:00:00')
        );

        $this->assertSame(
            ['2026-09-16 00:00:00', '2026-09-30 23:59:59'],
            $this->window(TargetPeriod::FIFTEEN_DAYS, '2026-09-22 10:00:00')
        );
    }

    public function test_fifteen_day_rollover_happens_on_the_sixteenth_not_fifteen_days_after_some_first_gift(): void
    {
        $closing = $this->window(TargetPeriod::FIFTEEN_DAYS, '2026-09-15 23:59:59');
        $opening = $this->window(TargetPeriod::FIFTEEN_DAYS, '2026-09-16 00:00:00');

        $this->assertSame(['2026-09-01 00:00:00', '2026-09-15 23:59:59'], $closing);
        $this->assertSame(['2026-09-16 00:00:00', '2026-09-30 23:59:59'], $opening);
    }

    public function test_second_fifteen_day_window_ends_with_the_month_however_long_the_month_is(): void
    {
        // February is the case a "+15 days" arithmetic would get wrong.
        $this->assertSame(
            ['2026-02-16 00:00:00', '2026-02-28 23:59:59'],
            $this->window(TargetPeriod::FIFTEEN_DAYS, '2026-02-20 10:00:00')
        );

        // 2028 is a leap year.
        $this->assertSame(
            ['2028-02-16 00:00:00', '2028-02-29 23:59:59'],
            $this->window(TargetPeriod::FIFTEEN_DAYS, '2028-02-20 10:00:00')
        );
    }

    // -------------------------------------------------------------- monthly

    public function test_monthly_window_is_the_calendar_month_and_rolls_over_at_midnight_on_the_first(): void
    {
        $closing = $this->window(TargetPeriod::MONTHLY, '2026-09-30 23:59:59');
        $opening = $this->window(TargetPeriod::MONTHLY, '2026-10-01 00:00:00');

        $this->assertSame(['2026-09-01 00:00:00', '2026-09-30 23:59:59'], $closing);
        $this->assertSame(['2026-10-01 00:00:00', '2026-10-31 23:59:59'], $opening);
    }

    // ----------------------------------------------------- one shared source

    public function test_every_window_is_contiguous_with_the_next_one_with_no_gap_and_no_overlap(): void
    {
        $this->setLegacyWeek(null);

        foreach (TargetPeriod::TYPES as $type) {
            $at = Carbon::parse('2026-09-06 13:41:07');
            [, $end] = TargetPeriod::bounds($type, $at);

            $next = TargetPeriod::nextStart($type, $at);

            $this->assertSame(
                $end->copy()->addSecond()->format('Y-m-d H:i:s'),
                $next->format('Y-m-d H:i:s'),
                "[{$type}] the next window must open the second the current one closes — a gap loses "
                . 'the gifts sent inside it and an overlap counts them twice.'
            );
        }
    }

    public function test_the_room_target_and_the_agency_target_read_the_same_window(): void
    {
        $this->setLegacyWeek(null);
        Carbon::setTestNow(Carbon::parse('2026-09-06 13:41:07'));

        $room = new \ReflectionMethod(RoomTargetService::class, 'periodBounds');
        $room->setAccessible(true);
        $service = new RoomTargetService();

        foreach (TargetPeriod::TYPES as $type) {
            $this->setAgencyPeriod($type);

            [$roomStart, $roomEnd] = $room->invoke($service, $type);
            [$agencyStart, $agencyEnd] = AgencyTargetPeriod::bounds();

            $this->assertSame(
                [$roomStart->format('Y-m-d H:i:s'), $roomEnd->format('Y-m-d H:i:s')],
                [$agencyStart->format('Y-m-d H:i:s'), $agencyEnd->format('Y-m-d H:i:s')],
                "[{$type}] the two features must not hold two opinions about where a period starts."
            );
        }
    }

    public function test_an_unset_or_unrecognised_agency_period_resolves_to_monthly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-06 13:41:07'));

        foreach ([null, '', 'quarterly', 'DAILY '] as $stored) {
            $this->setAgencyPeriod($stored);

            $this->assertSame(
                TargetPeriod::MONTHLY,
                AgencyTargetPeriod::type(),
                'Every agency target ever calculated ran over a calendar month; an unreadable '
                . 'setting must not silently start slicing that into days.'
            );
        }
    }

    public function test_a_targets_days_requirement_is_capped_by_the_window_it_is_measured_over(): void
    {
        // Owner, 2026-09-07, replacing his 2026-09-06 rule.
        //
        // The old rule waived hours and days on the daily and weekly windows and
        // counted them as MET, so a daily host collected both shares without
        // going live at all. The window is now what bounds the ask instead:
        // hours and days apply on every period, and a daily target simply
        // cannot require more than one day.
        $this->assertSame(1,  AgencyTargetPeriod::maxDays(TargetPeriod::DAILY));
        $this->assertSame(7,  AgencyTargetPeriod::maxDays(TargetPeriod::WEEKLY));
        $this->assertSame(15, AgencyTargetPeriod::maxDays(TargetPeriod::FIFTEEN_DAYS));

        // 30, not 31: the number an operator can satisfy in every month of the
        // year. 31 is unreachable in eleven of them.
        $this->assertSame(30, AgencyTargetPeriod::maxDays(TargetPeriod::MONTHLY));
    }

    public function test_an_unreadable_period_falls_back_to_the_monthly_cap(): void
    {
        $this->assertSame(
            AgencyTargetPeriod::maxDays(TargetPeriod::MONTHLY),
            AgencyTargetPeriod::maxDays('not-a-period'),
            'an unknown period must not hand out an unbounded days requirement'
        );
    }
}
