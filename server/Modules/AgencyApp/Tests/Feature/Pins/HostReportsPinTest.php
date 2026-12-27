<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Pins;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Modules\AgencyApp\Tests\Concerns\ComparesToAPin;

/**
 * Card 0 of the agencies split (John's plan, 11-16): the whole answer of the two host reports, before any of the code behind them moves.
 *   host-reports    POST /api/agencies/host-reports - the host's own centre (AgencyService::dailyReport). The read runs updateProgressOnly only
 *                   (#192): it refreshes user_target and never reprices money, so the earning it shows (12.5) is the world's seeded row;
 *                   the sweep reprices it (see the test of defect 5 below).
 *   host-report     GET /api/host-report/{id} - the agency owner looking at one of his hosts (AgencyService::hostReport)
 * One fixed world on 2026-10-15 12:00 UTC: a monthly ladder of 100,000 (host $70) and 200,000 (host $150) with no hours or days asked, a host
 * who made 150,000 this month (counter and gift ledger), 3 hours on the mic on the 10th and 1 hour on each of the 12th and the 13th (two quiet
 * days, which make no day at the 2 hours asked).
 */
final class HostReportsPinTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;
    use ComparesToAPin;

    private array $world;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['targets', 'target_generations', 'user_target_earnings', 'monthly_diamond_receives', 'gift_logs', 'live_times', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing");
            }
        }
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '1000', 'hours_days' => '2', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);

        // its own agency id (the shared 974001 may be left on a slot by another class); the newest generation is the ladder in force, no purge
        $this->world = $this->buildHostWithTargetsWorld(974311);
        TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
            ['diamonds' => 200000, 'usd' => 150, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 1, 1));

        $host = $this->world['host'];
        $agency = (int) $this->world['agency']->id;
        DB::table('users')->where('id', $host->id)->update(['name' => 'QA Pinned Host']);
        DB::table('agency_join_requests')->where('user_id', $host->id)->update(['updated_at' => '2026-10-01 09:00:00', 'created_at' => '2026-10-01 09:00:00']);
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 10, 'year' => 2026], ['monthly_diamond_received' => 150000]);
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => 150000, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agency, 'is_play' => 2, 'created_at' => '2026-10-10 15:00:00', 'updated_at' => '2026-10-10 15:00:00',
        ]);
        foreach ([['2026-10-10 10:00:00', 3.0], ['2026-10-12 20:00:00', 1.0], ['2026-10-13 18:00:00', 1.0]] as [$at, $hours]) {
            $start = Carbon::parse($at, 'UTC');
            DB::table('live_times')->insert([
                'uid' => $host->id, 'hours' => $hours, 'days' => 1, 'start_time' => $start->getTimestamp(),
                'end_time' => (string) $start->copy()->addMinutes((int) ($hours * 60))->getTimestamp(), 'created_at' => $start, 'updated_at' => $start,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    /** @return array<int|string, string> */
    private function ids(): array
    {
        $host = $this->world['host'];
        $owner = $this->world['owner'];

        return [
            $host->id => '{host.id}', (string) $host->uid => '{host.uid}',
            $owner->id => '{owner.id}', (string) $owner->uid => '{owner.uid}',
            $this->world['agency']->id => '{agency.id}',
            (string) \App\Support\Avatar::of($host->fresh()) => '{host.avatar}',
        ];
    }

    /** @var array<int, string> one token per person: a second token makes the first stale (CheckLatestToken answers 505) */
    private array $tokens = [];

    private function as(User $user): self
    {
        $token = $this->tokens[$user->id] ??= $user->createToken('pin')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_host_centre_answers_exactly_this(): void
    {
        $response = $this->as($this->world['host'])->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026]);

        $response->assertOk();
        $this->assertMatchesPin('host_reports_monthly', $response->json(), $this->ids());
    }

    /**
     * Why the centre above shows the seeded 12.5 and not the level's $70 (Salim 11-17, defect 5): reading the centre never moves money
     * (#192: it refreshes user_target only, updateProgressOnly); the open window's earning is repriced by the sweep, users:update-salaries
     * (calculateTarget). The sweep on the same world prices it at the level's host amount, and the next centre shows it.
     */
    public function test_the_read_never_reprices_and_the_sweep_prices_the_open_window_at_the_levels_amount(): void
    {
        $host = $this->world['host'];
        $open = fn () => DB::table('user_target_earnings')->where('user_id', $host->id)->where('is_finished', 0)->get();

        $this->as($host)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026])->assertOk();
        $this->assertSame(['12.5000'], $open()->pluck('earning_usd')->map(fn ($v) => (string) $v)->all(), 'the read moved no money');

        Cache::flush();
        Cache::forever('host_agency', 1);
        (new \Modules\AgencyApp\Services\Earnings\HostEarningsService($host->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);

        $this->assertSame(['70.0000'], $open()->pluck('earning_usd')->map(fn ($v) => (string) $v)->all(), 'the sweep prices the one open window at the host amount of the level reached');
        $after = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026]);
        $after->assertOk();
        $this->assertSame(70.0, (float) $after->json('data.window_salary'), 'the next centre shows the repriced window: ' . json_encode([$after->json('data.window_salary'), $after->json('data.user_salary'), $after->json('success'), $after->json('message')]));
    }

    /** the host's list of levels (agencies/all-targets) prices each level at what it pays the host (owner 11-11), as the centre does */
    public function test_the_list_of_levels_shows_what_each_level_pays_the_host(): void
    {
        $levels = $this->as($this->world['host'])->getJson('/api/agencies/all-targets')->assertOk()->json('data');

        $this->assertSame([[100000.0, 70.0], [200000.0, 150.0]], array_map(fn ($l) => [(float) $l['diamonds'], (float) $l['dollar_value']], $levels));
        // the host has 150,000 this month: the first level is reached, the second is not (a mutant answering "not reached" lived, 11-18)
        $this->assertSame([true, false], array_column($levels, 'achieved'));
    }

    /**
     * Defect 3 of the pins (Salim 11-17): the owner's report counts a day the way the target pays on it - that day alone reaches the hours
     * the agency settings ask (AchievedDay) - not a fixed 2 hours, and two quiet days do not add up to one. The world has 3h on the 10th and
     * 1h on each of the 12th and the 13th. total_hours is every hour of the month (5).
     */
    public function test_the_owners_report_counts_a_day_from_the_hours_setting_one_day_at_a_time(): void
    {
        $host = $this->world['host'];
        $days = function (string $setting) use ($host): int {
            DB::table('settings')->updateOrInsert(['key' => 'hours_days'], ['value' => $setting, 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches('hours_days');
            Cache::forget('hours_days');

            return (int) $this->as($this->world['owner'])->getJson('/api/host-report/' . $host->id)->assertOk()->json('data.days');
        };

        $this->assertSame(1, $days('2'), 'at 2 hours only the 10th counts: the 1 hour of the 12th and of the 13th do not add up to a day');
        $this->assertSame(3, $days('1'), 'at 1 hour the 10th, the 12th and the 13th count');
        $this->assertSame(1, $days('3'), 'at 3 hours the 10th still counts');
        $this->assertSame(0, $days('4'), 'at 4 hours no day counts');
        $this->assertSame(5.0, (float) $this->as($this->world['owner'])->getJson('/api/host-report/' . $host->id)->json('data.total_hours'), 'every hour of the month');
    }

    /** Mariam 11-17 (H4 on 1.7.86): a level written under the percentage model (no host amount) pays nothing, and says 0 - not its old `usd` arithmetic */
    public function test_a_level_without_a_host_amount_shows_0(): void
    {
        // the ladder's rows are history (no update): a newer generation whose first level carries no amounts, the model's saving hook off
        // so it does not turn the percentage into dollars the way a fixture of today would
        Target::withoutEvents(fn () => TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 70, 'agency_share' => 10, 'db_percentage' => 0, 'host_usd' => null, 'agency_usd' => null, 'bd_usd' => null, 'hours' => 0, 'days' => 0],
            ['diamonds' => 200000, 'usd' => 150, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 1, 2)));
        $this->assertNull(Target::currentLadder()->sortBy('diamonds')->first()->host_usd, 'the level in force has no host amount');

        $levels = $this->as($this->world['host'])->getJson('/api/agencies/all-targets')->assertOk()->json('data');

        $this->assertSame([[100000.0, 0.0], [200000.0, 150.0]], array_map(fn ($l) => [(float) $l['diamonds'], (float) $l['dollar_value']], $levels), 'the percentage model priced it at 70');
    }

    /**
     * Mariam 11-17 (T3 on 1.7.88): the day's hours are compared at four decimals (live_times.hours holds five since VoiceRooms'
     * 2026_11_16 migration), the way AchievedDay counts them: 1.99996 hours is a day of 2 hours, 1.99994 is not.
     */
    public function test_a_day_of_1_99996_hours_is_a_day_of_2_and_1_99994_is_not(): void
    {
        $host = $this->world['host'];
        foreach ([['2026-10-11 10:00:00', '1.99994'], ['2026-10-14 10:00:00', '1.99996']] as [$at, $hours]) {
            $start = Carbon::parse($at, 'UTC');
            DB::table('live_times')->insert([
                'uid' => $host->id, 'hours' => $hours, 'days' => 1, 'start_time' => $start->getTimestamp(),
                'end_time' => (string) $start->copy()->addSeconds(7200)->getTimestamp(), 'created_at' => $start, 'updated_at' => $start,
            ]);
        }
        $this->assertSame('1.99996', (string) DB::table('live_times')->where('uid', $host->id)->whereDate('created_at', '2026-10-14')->value('hours'), 'the column keeps the five decimals');

        $days = (int) $this->as($this->world['owner'])->getJson('/api/host-report/' . $host->id)->assertOk()->json('data.days');

        $this->assertSame(2, $days, 'the 10th (3 hours) and the 14th (1.99996) count at 2 hours; the 11th (1.99994) does not');
    }

    public function test_the_owner_looking_at_his_host_gets_exactly_this(): void
    {
        $response = $this->as($this->world['owner'])->getJson('/api/host-report/' . $this->world['host']->id);

        $response->assertOk();
        $this->assertMatchesPin('host_report_by_owner', $response->json(), $this->ids());
    }
}
