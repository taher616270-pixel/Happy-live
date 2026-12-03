<?php

namespace Modules\Ranking\Tests\Feature;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Console\FreezeLegacyWeekCommand;
use Carbon\CarbonInterface;
use Modules\Ranking\Ports\WeeklyPrizeLedger;
use Modules\Ranking\Ports\WeeklyPrizeLedgers;
use Modules\Ranking\Services\RankingScoreService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The ranking week is Sunday to Saturday, fixed (owner decision 2026-11-26): no setting, and no Carbon global, moves it. The week that is open when
 * this ships keeps its old bounds, and the days after it up to the first Sunday are one short week of their own; the one-off command records that
 * week and writes the freeze mark in the same transaction, as its last step, and never in a dry run.
 */
final class RankingFixedSundayWeekTest extends RegressionTestCase
{
    /** a server whose week started on Saturday (Nuo): the open week is Sat 11-21 .. Fri 11-27 */
    private const SATURDAY_START = ['start' => '2026-11-21 00:00:00.000000', 'end' => '2026-11-27 23:59:59.999999'];

    protected function setUp(): void
    {
        parent::setUp();
        // a weekly prize book of the add-on, if it is on, must not answer these: the tests tell the ledger what they want (rolled back with the test)
        if (\Illuminate\Support\Facades\Schema::hasTable('ranking_types')) {
            DB::table('ranking_types')->where('schedule', 'weekly')->update(['schedule' => 'daily']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushEventListeners();
        WeeklyPrizeLedgers::flush();
        parent::tearDown();
    }

    private function scores(): RankingScoreService
    {
        return app(RankingScoreService::class);
    }

    private function setRow(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    private function fmt(Carbon $c): string
    {
        return $c->format('Y-m-d H:i:s.u');
    }

    /** @return array{0: string, 1: string} */
    private function pair(array $window): array
    {
        return [$window[0]->toDateString(), $this->fmt($window[1])];
    }

    public function test_the_weekly_window_is_sunday_to_saturday_whatever_the_old_settings_or_carbon_say(): void
    {
        foreach (['monday', 'saturday', 'friday', null] as $old) {
            $this->setRow('week_start', $old);
            Carbon::setTestNow('2026-11-25 12:00:00'); // a Wednesday

            [$start, $end] = $this->scores()->periodWindow('weekly');

            $this->assertSame('2026-11-22 00:00:00.000000', $this->fmt($start), (string) $old);
            $this->assertSame('2026-11-28 23:59:59.999999', $this->fmt($end), (string) $old);
            $this->assertSame('2026-11-22', $this->scores()->bucketToken('weekly'), (string) $old);
            $this->assertSame(Carbon::SUNDAY, $this->scores()->weekStartDay());
        }
    }

    public function test_a_removed_setting_does_not_make_the_week_monday(): void
    {
        DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->delete();
        Cache::flush();
        Carbon::setTestNow('2026-11-25 12:00:00');

        $this->assertSame(Carbon::SUNDAY, $this->scores()->weekStartDay());
        $this->assertSame('2026-11-22', $this->scores()->periodWindow('weekly')[0]->toDateString());
    }

    public function test_a_saturday_start_week_closes_on_friday_and_the_saturday_is_one_short_week_of_its_own(): void
    {
        $this->setRow(RankingScoreService::LEGACY_WEEK_KEY, json_encode(self::SATURDAY_START));

        Carbon::setTestNow('2026-11-25 12:00:00');
        [$start, $end] = $this->scores()->periodWindow('weekly');
        $this->assertSame(['2026-11-21', '2026-11-27 23:59:59.999999'], [$start->toDateString(), $this->fmt($end)], 'the open week keeps its bounds');
        $this->assertSame('2026-11-21', $this->scores()->bucketToken('weekly'), 'the live bucket keeps its key');

        $previousEnd = $end;
        foreach (['2026-11-28 12:00:00' => ['2026-11-28', '2026-11-28 23:59:59.999999'], '2026-12-02 12:00:00' => ['2026-11-29', '2026-12-05 23:59:59.999999']] as $at => [$wantStart, $wantEnd]) {
            Carbon::setTestNow($at);
            [$start, $end] = $this->scores()->periodWindow('weekly');
            $this->assertSame([$wantStart, $wantEnd], [$start->toDateString(), $this->fmt($end)], $at);
            $this->assertSame($previousEnd->copy()->addMicrosecond()->toDateString(), $start->toDateString(), 'no gap and no overlap');
            $previousEnd = $end;
        }
    }

    public function test_the_payout_days_of_a_saturday_start_server_are_the_saturday_and_the_sunday(): void
    {
        $this->setRow(RankingScoreService::LEGACY_WEEK_KEY, json_encode(self::SATURDAY_START));

        Carbon::setTestNow('2026-11-28 00:00:10');
        $this->assertSame(['2026-11-21', '2026-11-27 23:59:59.999999'], $this->pair($this->scores()->previousWeekWindow()), 'Saturday pays the week that closed on Friday');

        Carbon::setTestNow('2026-11-29 00:00:10');
        $this->assertSame(['2026-11-28', '2026-11-28 23:59:59.999999'], $this->pair($this->scores()->previousWeekWindow()), 'Sunday pays the Saturday alone');

        Carbon::setTestNow('2026-12-06 00:00:10');
        $this->assertSame(['2026-11-29', '2026-12-05 23:59:59.999999'], $this->pair($this->scores()->previousWeekWindow()), 'then plain Sunday weeks');

        Carbon::setTestNow('2026-12-02 00:00:10');
    }

    public function test_a_dry_run_writes_neither_the_week_nor_the_mark(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $this->setRow('week_start', 'saturday');

        $this->assertSame(0, Artisan::call('ranking:freeze-legacy-week'));

        $this->assertSame(0, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->count());
        $this->assertSame(0, DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->count(), 'a dry run never writes the mark');
    }

    public function test_apply_records_the_open_week_and_writes_the_mark_as_a_utc_time(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $this->setRow('week_start', 'saturday');

        Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);

        $this->assertSame(self::SATURDAY_START, json_decode((string) DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->value('value'), true));
        $this->assertSame('2026-11-25 12:00:00', DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->value('value'));
        $this->assertContains(FreezeLegacyWeekCommand::MARK, \App\Support\RetireWeekSettings::FREEZE_MARKS, 'it is the mark the retiring waits for');
    }

    public function test_the_mark_is_written_in_utc_when_the_app_runs_in_cairo_time(): void
    {
        $zone = date_default_timezone_get();
        config(['app.timezone' => 'Africa/Cairo']);
        date_default_timezone_set('Africa/Cairo');
        try {
            Carbon::setTestNow(Carbon::parse('2026-11-25 12:00:00', 'Africa/Cairo')); // 10:00 UTC
            $this->setRow('week_start', 'sunday');

            Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);

            $this->assertSame('2026-11-25 10:00:00', DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->value('value'), 'UTC, never the time of the app');
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function test_the_week_falls_back_to_the_old_monday_when_nothing_names_it(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->delete();

        Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);

        $stored = json_decode((string) DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->value('value'), true);
        $this->assertSame('2026-11-23 00:00:00.000000', $stored['start'], 'the old default, Monday, is what is recorded');
    }

    public function test_a_server_already_on_sunday_records_no_week_but_is_marked(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $this->setRow('week_start', 'sunday');

        Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);

        $this->assertSame(0, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->count());
        $this->assertNotSame('', (string) DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->value('value'), 'without the mark the retiring would refuse for ever');
    }

    public function test_a_week_already_recorded_is_never_overwritten_even_when_it_has_ended(): void
    {
        $this->setRow('week_start', 'monday');
        $old = json_encode(self::SATURDAY_START);
        $this->setRow(RankingScoreService::LEGACY_WEEK_KEY, $old);
        Carbon::setTestNow('2026-12-10 12:00:00'); // long after it ended

        Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);
        Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);

        $this->assertSame($old, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->value('value'));
        $this->assertSame(1, DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->count());
    }

    public function test_when_the_mark_cannot_be_written_the_week_is_not_recorded_either(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $this->setRow('week_start', 'saturday');
        Setting::saving(function (Setting $row) {
            if ($row->key === FreezeLegacyWeekCommand::MARK) {
                throw new \RuntimeException('the mark cannot be written');
            }
        });

        try {
            Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]);
            $this->fail('the failure of the last step was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('the mark cannot be written', $e->getMessage());
        }

        $this->assertSame(0, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->count(), 'the mark is the last step of one transaction: nothing stays without it');
    }

    /** a weekly prize book that says what the test tells it */
    private function ledger(bool $has, bool $paid): void
    {
        app(WeeklyPrizeLedgers::class)->register(new class($has, $paid) implements WeeklyPrizeLedger {
            public function __construct(private bool $has, private bool $paid)
            {
            }

            public function hasWeeklyPrizes(): bool
            {
                return $this->has;
            }

            public function paidSince(CarbonInterface $at): bool
            {
                return $this->paid;
            }
        });
    }

    public function test_the_freeze_refuses_and_writes_nothing_while_the_prize_of_the_week_before_is_unpaid(): void
    {
        Carbon::setTestNow('2026-11-28 10:00:00'); // the Saturday the open week began: the old schedule should have paid 11-21..11-27 at its midnight
        $this->setRow('week_start', 'saturday');
        $this->ledger(true, false);

        $this->assertSame(1, Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]));
        $this->assertStringContainsString('weekly-ranking --from=2026-11-21 --to=2026-11-27', Artisan::output());
        $this->assertSame(0, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->count(), 'the week the new code would then lose is not recorded');
        $this->assertSame(0, DB::table('settings')->where('key', FreezeLegacyWeekCommand::MARK)->count(), 'and no mark');
    }

    public function test_the_freeze_goes_on_when_the_week_before_is_paid_or_nothing_is_set_up_or_the_operator_says_so(): void
    {
        Carbon::setTestNow('2026-11-28 10:00:00');
        $this->setRow('week_start', 'saturday');

        $this->ledger(true, true);
        $this->assertSame(0, Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]), 'paid');
        DB::table('settings')->whereIn('key', [RankingScoreService::LEGACY_WEEK_KEY, FreezeLegacyWeekCommand::MARK])->delete();
        Cache::flush();

        WeeklyPrizeLedgers::flush();
        $this->assertSame(0, Artisan::call('ranking:freeze-legacy-week', ['--apply' => true]), 'no weekly prize book at all');
        DB::table('settings')->whereIn('key', [RankingScoreService::LEGACY_WEEK_KEY, FreezeLegacyWeekCommand::MARK])->delete();
        Cache::flush();

        $this->ledger(true, false);
        $this->assertSame(0, Artisan::call('ranking:freeze-legacy-week', ['--apply' => true, '--prize-checked' => true]), 'the operator checked the week had nothing to pay');
        $this->assertSame(1, DB::table('settings')->where('key', RankingScoreService::LEGACY_WEEK_KEY)->count());
    }
}
