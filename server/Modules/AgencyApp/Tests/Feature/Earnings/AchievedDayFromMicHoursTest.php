<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Earnings;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Classes\AgencySettingsRule;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Support\AchievedDay;
use Modules\AgencyApp\Support\MicHours;
use Tests\TestCase;

/**
 * Owner 11-16: an achieved day is a day on which the host was on a mic, in any voice room, for the hours the admin set ("the hours on the
 * mic in the voice rooms that count a day"), in one sitting or several; twelve hours at most. The hours and the days of a target are read
 * from the one source, the rooms' mic log through the MicHours port. The rows below are written as the rooms write a closed mic sitting
 * (live_times: start, end, hours, the day it started).
 */
final class AchievedDayFromMicHoursTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('live_times') || ! app(MicHours::class)->installed()) {
            $this->markTestSkipped('the voice rooms (the mic log) are not installed here');
        }
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 23, 30, 0));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hoursSetting(?string $value): void
    {
        DB::table('settings')->where('key', AchievedDay::SETTING_KEY)->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => AchievedDay::SETTING_KEY, 'value' => $value]);
        }
        Cache::flush();
    }

    /** one closed mic sitting, as the rooms book it: on the day it started */
    private function sitting(int $userId, string $start, int $minutes): void
    {
        $from = Carbon::parse($start);
        DB::table('live_times')->insert([
            'uid' => $userId, 'start_time' => $from->timestamp, 'end_time' => (string) $from->copy()->addMinutes($minutes)->timestamp,
            'hours' => (string) round($minutes / 60, 2), 'created_at' => $from, 'updated_at' => $from,
        ]);
    }

    private function days(int $userId, string $from = '2026-09-01 00:00:00', string $to = '2026-09-30 23:59:59'): int
    {
        return AchievedDay::countIn(app(MicHours::class)->dailyHours($userId, $from, $to));
    }

    public function test_two_hours_in_two_sittings_count_a_day(): void
    {
        $this->hoursSetting('2');
        $host = User::factory()->create();
        $this->sitting($host->id, '2026-09-10 10:00:00', 60); // one room
        $this->sitting($host->id, '2026-09-10 20:15:00', 60); // another room, later the same day

        $this->assertSame(1, $this->days($host->id));
    }

    public function test_one_hour_fifty_nine_is_not_a_day(): void
    {
        $this->hoursSetting('2');
        $host = User::factory()->create();
        $this->sitting($host->id, '2026-09-10 10:00:00', 60);
        $this->sitting($host->id, '2026-09-10 12:00:00', 59);

        $this->assertSame(0, $this->days($host->id));

        $this->hoursSetting('1.5');
        $this->assertSame(1, $this->days($host->id), 'the admin\'s number decides');
    }

    public function test_the_hours_are_the_admins_and_twelve_at_most(): void
    {
        $rule = new AgencySettingsRule();
        foreach (['1', '2', '1.5', '12'] as $ok) {
            $this->assertNull($rule->refusal([AchievedDay::SETTING_KEY => $ok]), $ok);
        }
        foreach (['12.5', '13', '0', '-1', 'x', ''] as $bad) {
            $this->assertNotNull($rule->refusal([AchievedDay::SETTING_KEY => $bad]), $bad);
        }

        $this->hoursSetting('20');
        $this->assertSame(2.0, AchievedDay::hours(), 'a stored value above twelve is not read: two hours');
        $this->hoursSetting(null);
        $this->assertSame(2.0, AchievedDay::hours(), 'unset: two hours, as always');
        $this->hoursSetting('3');
        $this->assertSame(3.0, AchievedDay::hours());
    }

    /** the target's days are the mic log's days at the admin's hours, not the rooms' own counter (bumped at a fixed hour) */
    public function test_the_target_days_come_from_the_mic_log_at_the_admins_hours(): void
    {
        $this->hoursSetting('2');
        $host = User::factory()->create(['monthly_days' => 9]);
        $this->sitting($host->id, '2026-09-03 10:00:00', 120);
        $this->sitting($host->id, '2026-09-04 10:00:00', 90); // short of two hours
        $this->sitting($host->id, '2026-09-05 09:00:00', 70);
        $this->sitting($host->id, '2026-09-05 18:00:00', 50); // two sittings, two hours

        $service = new HostEarningsService($host->fresh(), month: 9, year: 2026);
        $times = (object) ['uid' => $host->id, 'hnum' => 5.5, 'dnum' => 4];
        $days = (new \ReflectionMethod($service, 'daysInPeriod'))->invoke($service, $host->fresh(), $times);

        $this->assertSame(2, $days, 'the 3rd and the 5th; not the counter (9), not the rows (4)');
    }

    /** Youssef's review (A05): an unset or a wrong value reads as two hours; a right one as itself */
    public function test_unset_and_invalid_hours_read_as_two(): void
    {
        $this->hoursSetting(null);
        $this->assertSame(2.0, AchievedDay::hours());
        foreach (['0', '-1', '12.0001', '13', '24', 'abc', '', ' ', 'NaN', 'INF', '1e2', '0x5', '[2]'] as $bad) {
            $this->hoursSetting($bad);
            $this->assertSame(2.0, AchievedDay::hours(), "bad [{$bad}]");
            $this->assertFalse(AchievedDay::valid($bad), "valid? [{$bad}]");
        }
        foreach (['0.5' => 0.5, '12' => 12.0, '2' => 2.0, '1e1' => 10.0, '11.99' => 11.99] as $value => $hours) {
            $this->hoursSetting((string) $value);
            $this->assertSame($hours, AchievedDay::hours(), (string) $value);
        }
    }

    /** the days are exactly the days that reach the hours; a row with no or a bad number adds none */
    public function test_days_count_exactly_the_days_that_reach_the_hours(): void
    {
        $days = [['hours' => 2.0, 'date' => 'a'], ['hours' => 1.9999, 'date' => 'b'], ['hours' => 1.99, 'date' => 'c'], ['hours' => 5.0, 'date' => 'd'], ['hours' => 0.0, 'date' => 'e'], ['hours' => -3.0, 'date' => 'f'], ['hours' => 'x', 'date' => 'g'], ['date' => 'h']];
        $this->assertSame(2, AchievedDay::countIn($days, 2.0));
        $this->assertSame(0, AchievedDay::countIn([], 2.0));
        $this->assertSame(1, AchievedDay::countIn([['hours' => 12.0, 'date' => 'a']], 12.0));
        $this->assertSame(0, AchievedDay::countIn([['hours' => 11.99, 'date' => 'a']], 12.0));
    }
}
