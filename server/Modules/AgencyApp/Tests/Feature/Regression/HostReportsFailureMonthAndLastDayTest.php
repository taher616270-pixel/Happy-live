<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Contracts\TargetLadder;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * POST /api/agencies/host-reports, the host's own centre ("Agency Center" of a host), found on a client's server (Snapy, 12-01): the page
 * under the agency's header said "Could not load" and the server's log had nothing to say.
 *   1. a failure inside the report was a bare 500 with no log line of its own: it is now logged whole and answers a clear refusal (407, like
 *      agency_data) that carries none of the exception's words;
 *   2. the app builds the month from "2026 / 12" split on '/', so it arrives as " 12": the global TrimStrings middleware takes the space
 *      off before the controller asks whether the month is one (checked: the answer was never a 422 for it, so no code of ours was added;
 *      these two tests keep it so if that middleware is ever changed or skipped for this route);
 *   3. the report ran to the month's last day when asked for the current month (month and year are text, the clock's are ints, a strict
 *      compare was never true): it now stops at today.
 */
class HostReportsFailureMonthAndLastDayTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agency_join_requests', 'gift_logs', 'user_target_earnings', 'live_times', 'settings'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function host(): User
    {
        $owner = User::factory()->create();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $host = User::factory()->create(['agency_id' => $agencyId]);
        DB::table('agency_join_requests')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $host;
    }

    private function as(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_a_failure_inside_the_report_is_logged_whole_and_answers_a_clear_refusal_not_a_500(): void
    {
        $host = $this->host();
        // the ladder the report asks for the next level fails with words that must never reach the host
        $this->app->bind(TargetLadder::class, fn () => new class implements TargetLadder {
            public function levels(?\Carbon\CarbonInterface $at = null): \Illuminate\Database\Eloquent\Collection { throw new \RuntimeException('SQLSTATE secret_table_name'); }
            public function level(int $id): ?\Illuminate\Database\Eloquent\Model { throw new \RuntimeException('SQLSTATE secret_table_name'); }
            public function levelAbove(int|float|string|null $diamonds): ?\Illuminate\Database\Eloquent\Model { throw new \RuntimeException('SQLSTATE secret_table_name'); }
            public function lastUnderUsd(int|float|string|null $usd): ?\Illuminate\Database\Eloquent\Model { throw new \RuntimeException('SQLSTATE secret_table_name'); }
            public function levelOf(\Illuminate\Database\Eloquent\Model $owner, string $foreignKey): \Illuminate\Database\Eloquent\Relations\BelongsTo { throw new \RuntimeException('SQLSTATE secret_table_name'); }
        });
        Log::spy();

        $res = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => now()->format('m'), 'year' => now()->year]);

        $res->assertStatus(407);
        $res->assertJsonPath('success', false);
        $this->assertStringNotContainsString('secret_table_name', (string) $res->getContent());
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => $message === 'dailyReport: the host report failed'
                && ($context['exception'] ?? null) instanceof \RuntimeException
                && (int) $context['user_id'] === (int) $host->id
        )->once();
    }

    public function test_the_ratio_refusal_raised_by_the_report_itself_keeps_its_422_and_its_own_words(): void
    {
        $host = $this->host();
        $this->app->bind(TargetLadder::class, fn () => new class implements TargetLadder {
            public function levels(?\Carbon\CarbonInterface $at = null): \Illuminate\Database\Eloquent\Collection { throw new \Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured('ratio'); }
            public function level(int $id): ?\Illuminate\Database\Eloquent\Model { throw new \Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured('ratio'); }
            public function levelAbove(int|float|string|null $diamonds): ?\Illuminate\Database\Eloquent\Model { throw new \Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured('ratio'); }
            public function lastUnderUsd(int|float|string|null $usd): ?\Illuminate\Database\Eloquent\Model { throw new \Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured('ratio'); }
            public function levelOf(\Illuminate\Database\Eloquent\Model $owner, string $foreignKey): \Illuminate\Database\Eloquent\Relations\BelongsTo { throw new \Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured('ratio'); }
        });

        $res = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => now()->format('m'), 'year' => now()->year]);

        $res->assertStatus(422);
        $res->assertJsonPath('message', __('earnings_distribution_ratio_misconfigured'));
    }

    public function test_a_month_with_a_space_around_it_is_taken_not_refused(): void
    {
        $host = $this->host();

        $res = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => ' ' . now()->month, 'year' => now()->year . ' ']);

        $res->assertStatus(200);
        $res->assertJsonPath('success', true);
    }

    public function test_a_real_bad_month_is_still_refused_after_the_space_is_taken_off(): void
    {
        $host = $this->host();

        // one token per person: a second one makes the first stale (CheckLatestToken answers 505)
        $asHost = $this->as($host);
        $asHost->postJson('/api/agencies/host-reports', ['month' => ' 13 ', 'year' => '2026'])->assertStatus(422);
        $asHost->postJson('/api/agencies/host-reports', ['month' => '1 OR 1=1', 'year' => '2026'])->assertStatus(422);
    }

    public function test_the_report_of_the_current_month_stops_at_today(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC', 'created_at' => now(), 'updated_at' => now()]);
        \App\Helpers\Common::forgetSettingCaches('timezone');
        $host = $this->host();

        $days = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026])->assertStatus(200)->json('data.daly_reports');

        $this->assertCount(15, $days);
        $this->assertSame('15-10', end($days)['day']);
    }

    public function test_the_report_of_a_past_month_still_runs_to_its_last_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC', 'created_at' => now(), 'updated_at' => now()]);
        \App\Helpers\Common::forgetSettingCaches('timezone');
        $host = $this->host();

        $days = $this->as($host)->postJson('/api/agencies/host-reports', ['month' => '9', 'year' => 2026])->assertStatus(200)->json('data.daly_reports');

        $this->assertCount(30, $days);
    }
    private function atClock(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when, 'UTC'));
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC', 'created_at' => now(), 'updated_at' => now()]);
        \App\Helpers\Common::forgetSettingCaches('timezone');
    }

    public function test_on_the_first_of_december_the_new_month_has_one_day_and_november_runs_to_its_30th(): void
    {
        $this->atClock('2026-12-01 00:05:00');
        $host = $this->host();
        $asHost = $this->as($host);

        $dec = $asHost->postJson('/api/agencies/host-reports', ['month' => '12', 'year' => '2026'])->assertStatus(200)->json('data.daly_reports');
        $this->assertCount(1, $dec);
        $this->assertSame('01-12', $dec[0]['day']);

        $nov = $asHost->postJson('/api/agencies/host-reports', ['month' => '11', 'year' => '2026'])->assertStatus(200)->json('data.daly_reports');
        $this->assertCount(30, $nov);
        $this->assertSame('30-11', end($nov)['day']);
    }

    public function test_on_the_last_day_of_november_the_report_ends_today_and_december_is_still_refused_as_empty_not_a_500(): void
    {
        $this->atClock('2026-11-30 23:59:00');
        $host = $this->host();
        $asHost = $this->as($host);

        $nov = $asHost->postJson('/api/agencies/host-reports', ['month' => '11', 'year' => '2026'])->assertStatus(200)->json('data.daly_reports');
        $this->assertCount(30, $nov);

        $asHost->postJson('/api/agencies/host-reports', ['month' => '12', 'year' => '2026'])->assertStatus(200);
    }

    public function test_every_target_period_answers_200_on_the_first_of_december_and_the_first_of_january(): void
    {
        $host = $this->host();
        foreach (['daily', 'weekly', 'fifteen_days', 'monthly'] as $period) {
            foreach (['2026-12-01 00:05:00' => ['12', '2026'], '2027-01-01 00:05:00' => ['1', '2027']] as $when => [$m, $y]) {
                $this->atClock($when);
                DB::table('settings')->updateOrInsert(['key' => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY], ['value' => $period, 'created_at' => now(), 'updated_at' => now()]);
                \App\Helpers\Common::forgetSettingCaches(\Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY);
                Cache::flush();
                $this->app['auth']->forgetGuards();
                $host->tokens()->delete();
                $token = $host->createToken('qa')->plainTextToken;
                Cache::forget('latest_token_id_' . $host->id);
                $res = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/host-reports', ['month' => $m, 'year' => $y]);
                $res->assertStatus(200);
                $this->assertCount(1, $res->json('data.daly_reports'), "{$period} {$when}");
            }
        }
    }
}
