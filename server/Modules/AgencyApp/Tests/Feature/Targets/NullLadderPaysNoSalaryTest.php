<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Contracts\TargetLadder;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\NullTargetLadder;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;

/**
 * D2 (Salim 11-17), Mariam's review of card 4 (11-18, P2): without the Targets feature the agencies bind NullTargetLadder - the whole sweep
 * runs on no ladder: calculateTarget, ProcessTargetDiamonds, the host centre and the agency's reports answer, no salary is paid and
 * nothing crashes. The control: the same world on the real ladder pays a row.
 */
final class NullLadderPaysNoSalaryTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;

    private function world(): array
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '1000', 'agency_target_period' => 'monthly', 'hours_days' => '2'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($k);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
        $world = $this->buildHostWithTargetsWorld(974777);
        $g = TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 1, 1));
        $agency = (int) $world['agency']->id;
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $world['host']->id, 'agency_id' => $agency, 'month' => 10, 'year' => 2026], ['monthly_diamond_received' => 150000]);
        DB::table('gift_logs')->insert(['type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => 150000, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $world['host']->id, 'agency_id' => $agency, 'is_play' => 2, 'created_at' => '2026-10-10 15:00:00', 'updated_at' => '2026-10-10 15:00:00']);

        return [$world, Target::where('generation_id', $g->id)->first()];
    }

    private function earnings(array $world): array
    {
        return [
            DB::table('user_target_earnings')->where('user_id', $world['host']->id)->get(['earning_usd', 'target_id', 'is_finished'])->map(fn ($r) => (array) $r)->all(),
            DB::table('agency_target_earnings')->where('agency_id', $world['agency']->id)->count(),
        ];
    }

    public function test_the_control_the_real_ladder_pays_a_row(): void
    {
        [$world] = $this->world();
        (new HostEarningsService($world['host']->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);
        $rows = $this->earnings($world)[0];
        $engine = array_values(array_filter($rows, fn ($r) => $r['target_id'] !== null));
        $this->assertNotEmpty($engine, 'the engine writes a row on a level of the real ladder ' . json_encode($rows));
        $this->assertGreaterThan(0, (float) $engine[0]['earning_usd'], json_encode($rows));
    }

    public function test_on_the_null_ladder_the_sweep_the_confirmation_and_the_reports_pay_nothing_and_answer(): void
    {
        [$world, $level] = $this->world();
        $this->app->instance(TargetLadder::class, new NullTargetLadder());
        // the world's own seed row (12.5, no level) is there before the engine runs: what the engine pays is the difference, on a level
        $paid = fn () => array_sum(array_map(fn ($r) => (float) $r['earning_usd'], $this->earnings($world)[0]));
        $onALevel = fn () => count(array_filter($this->earnings($world)[0], fn ($r) => $r['target_id'] !== null));
        $before = $paid();
        (new HostEarningsService($world['host']->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);
        $this->assertSame($before, $paid(), 'D2: no ladder = no salary ' . json_encode($this->earnings($world)));
        $this->assertSame(0, $onALevel(), 'no row on a level');
        (new ProcessTargetDiamonds($level))->handle();
        $this->assertSame($before, $paid());
        $this->assertSame(0, $onALevel());
        // the reads
        $tok = $world['owner']->createToken('p')->plainTextToken;
        Cache::forget('latest_token_id_' . $world['owner']->id);
        $this->withHeader('Authorization', 'Bearer ' . $tok)->getJson('/api/agency-total-reports?agency_id=' . $world['agency']->id)->assertOk();
        $this->withHeader('Authorization', 'Bearer ' . $tok)->getJson('/api/agency-data')->assertOk();
        $hostToken = $world['host']->createToken('p')->plainTextToken;
        Cache::forget('latest_token_id_' . $world['host']->id);
        $centre = $this->withHeader('Authorization', 'Bearer ' . $hostToken)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026]);
        $centre->assertOk();
        $this->assertNull($centre->json('data.next_target'), 'no next level in the host centre');
        $this->assertSame([], $this->withHeader('Authorization', 'Bearer ' . $hostToken)->getJson('/api/agencies/all-targets')->assertOk()->json('data'), 'no level listed');
        $row = new \Modules\AgencyApp\Entities\UserTargetEarning();
        $row->forceFill(['target_id' => $level->id]);
        $this->assertNull($row->target);
    }

    /** the null ladder while the Targets feature is open: one warning a process, none with Targets closed (Mariam 11-18, P3) */
    public function test_the_null_ladder_with_targets_open_warns_once(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'targets'], ['name' => 'targets', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \App\Support\FeatureSwitch::flush();
        Cache::flush();
        \Illuminate\Support\Facades\Log::spy();
        $this->app->forgetInstance(TargetLadder::class);
        $this->app->singleton(TargetLadder::class, NullTargetLadder::class);

        app(TargetLadder::class);
        app(TargetLadder::class);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => str_contains($message, 'the target ladder is the null one'));
        \App\Support\FeatureSwitch::flush();
    }
}
