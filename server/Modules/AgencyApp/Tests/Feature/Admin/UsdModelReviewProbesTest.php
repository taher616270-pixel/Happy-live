<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Karam's probes of the dollars model (11-11), kept as tests, on the target pages since 11-18 (the system, the levels and the unit each a
 * page of its own, the levels and the unit in percentages of their value at the coin price): a save of the levels page with nothing
 * changed writes no generation and closes no window (the BD's share is read as the page shows it while the add-on is absent); a switch
 * carries the host's 40,000 as $4; the system page writes no level whatever it is posted (the ladder change would close the windows
 * before the switch could queue them); the convert command turns a legacy ladder and policy into amounts once; a percent row written
 * with no rate configured lands with no amounts instead of dollars frozen at the 1.0 fallback.
 */
class UsdModelReviewProbesTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;

    private Admin $admin;

    /** the 'bd.installed' registration as the boot left it, put back in tearDown (FeatureCalls is static: it outlives the test) */
    private ?array $bootBdCall = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBdCall = $this->featureCalls()['bd.installed'] ?? null;
        $this->buildTheWorld();
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'kp_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'karam probe admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
    }

    protected function tearDown(): void
    {
        $calls = $this->featureCalls();
        unset($calls['bd.installed']);
        if ($this->bootBdCall !== null) {
            $calls['bd.installed'] = $this->bootBdCall;
        }
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $calls);
        $this->restoreAppSettingsFiles();
        DB::table('admin_role_users')->where('user_id', $this->admin->id)->delete();
        DB::table('admin_users')->where('id', $this->admin->id)->delete();
        $this->cleanUpTheWorld();
        parent::tearDown();
    }

    private function featureCalls(): array
    {
        return (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    /** the BD add-on absent for this test: the Bd module registers 'bd.installed' at boot wherever it is enabled */
    private function withoutBdAddon(): void
    {
        $calls = $this->featureCalls();
        unset($calls['bd.installed']);
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $calls);
        $this->assertFalse(\Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled(), 'the probe needs the BD add-on absent');
    }

    /** what the browser posts from a page: every rendered levels[..]/unit[..] input with its value (the template row excluded) */
    private function formAsRendered(string $page = 'agency-target-levels'): array
    {
        $this->pinTheCoinPrice();
        $html = $this->actingAs($this->admin, 'admin')->get('/admin/' . $page)->assertStatus(200)->getContent();
        $html = preg_replace('/<template.*?<\/template>/s', '', $html);
        preg_match_all('/<input[^>]*name="((?:levels|unit)\[[^"]*)"[^>]*value="([^"]*)"/', $html, $m, PREG_SET_ORDER);
        $pairs = [];
        foreach ($m as $one) {
            $pairs[] = urlencode(html_entity_decode($one[1])) . '=' . urlencode(html_entity_decode($one[2]));
        }
        parse_str(implode('&', $pairs), $data);

        return $data;
    }

    private function submit(string $page, array $data)
    {
        $this->pinTheCoinPrice();

        return $this->actingAs($this->admin, 'admin')->post('/admin/' . $page, $data);
    }

    private function settleLatestSwitch(): int
    {
        $changeId = (int) DB::table('unit_target_system_changes')->max('id');
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        return $changeId;
    }

    public function test_A_resaving_the_page_unchanged_without_bd_addon_writes_no_ladder_and_keeps_windows_open(): void
    {
        $this->withoutBdAddon();
        $this->saveLadderOnTheTargetPage($this->admin, [[100000, '70', '10']])->assertSessionHasNoErrors();
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 40000);
        $gens = DB::table('target_generations')->count();

        $form = $this->formAsRendered();
        $this->submit('agency-target-levels', $form)->assertSessionHasNoErrors();

        fwrite(STDERR, "\n[A] posted levels=" . json_encode($form['levels'] ?? null) . " gens before={$gens} after=" . DB::table('target_generations')->count() . ' row=' . json_encode(UserTargetEarning::find($row->id)->only(['is_finished', 'closed_by'])) . ' flash=' . session('agency_target_saved') . "\n");
        $this->assertSame($gens, DB::table('target_generations')->count(), 'a save with nothing changed wrote a new generation');
        $this->assertSame(0, (int) UserTargetEarning::find($row->id)->is_finished, 'a save with nothing changed closed the host window (ladder change)');
    }

    private function switchScenario(bool $bd, bool $editLevel): array
    {
        if ($bd) {
            if (! FeatureCalls::has('bd.installed')) {
                FeatureCalls::register('bd.installed', 'agencies', fn (): bool => true);
            }
        } else {
            $this->withoutBdAddon();
        }
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        // the system page: the choice and the confirmation, nothing else (a level posted with it is not read)
        $form = $editLevel ? ['levels' => [['threshold' => '100000', 'host_percent' => '71', 'agency_percent' => '10', 'app_percent' => '19']]] : [];
        $this->submit('agency-target-system', ['target_system' => 'units', 'confirm_switch' => '1'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
        $changeId = $this->settleLatestSwitch();
        $queued = $this->queueRow($changeId, $host);
        fwrite(STDERR, "\n[" . ($bd ? 'bd' : 'nobd') . ($editLevel ? '+edit' : '') . "] queued=" . json_encode($queued ? ['state' => $queued->state, 'carry' => $queued->carry_diamonds] : null) . " paid=" . bcsub($this->hostBalance($host), $before, 4) . "\n");

        return [$host, $before, $queued];
    }

    public function test_B_switch_to_units_on_the_page_without_bd_addon_carries_the_40000(): void
    {
        [$host, $before, $queued] = $this->switchScenario(false, false);
        $this->assertNotNull($queued, 'the host was not queued: his window was closed before the switch');
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4), 'the 40,000 carry paid $4');
    }

    public function test_C_switch_to_units_on_the_page_with_bd_addon_carries_the_40000(): void
    {
        [$host, $before, $queued] = $this->switchScenario(true, false);
        $this->assertNotNull($queued);
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4));
    }

    /** a switch and a ladder edit never share one save: the system page writes no level whatever is posted with it, and the 40,000 carry */
    public function test_D_a_level_posted_with_a_switch_is_not_written_and_the_carry_holds(): void
    {
        $gens = DB::table('target_generations')->count() + 1; // the scenario's ladder
        [$host, $before, $queued] = $this->switchScenario(true, true);

        $this->assertSame($gens, DB::table('target_generations')->count(), 'the ladder was not written');
        $this->assertNotNull($queued, 'the host was queued: his window was not closed by a ladder change');
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4));
    }

    public function test_E_convert_command_turns_a_legacy_ladder_and_policy_into_amounts_once(): void
    {
        $now = Carbon::now();
        $genId = DB::table('target_generations')->insertGetId(['effective_from' => $now->copy()->subMonth(), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('targets')->insert(['generation_id' => $genId, 'level' => 1, 'diamonds' => 100000, 'usd' => 70, 'agency_share' => 10, 'db_percentage' => 5, 'app_profit_percentage' => 15, 'hours' => 3, 'days' => 2, 'moment' => '', 'reel' => '', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('unit_target_policies')->insert(['unit_diamonds' => 10000, 'unit_amount' => '1.0000', 'agency_percent' => '10.00', 'bd_percent' => '5.00', 'effective_from' => $now->copy()->subMinute()->format('Y-m-d H:i:s'), 'created_at' => $now, 'updated_at' => $now]);
        $this->assertNull(\Modules\AgencyApp\Services\Earnings\TierAmounts::of(\Modules\AgencyApp\Entities\Target::currentLadder()->first()));

        $gens = DB::table('target_generations')->count();
        $this->artisan('appgo:targets-usd-amounts')->assertExitCode(0);
        $this->assertSame($gens, DB::table('target_generations')->count(), 'dry run wrote');

        Carbon::setTestNow($now->copy()->addSecond());
        $this->artisan('appgo:targets-usd-amounts', ['--apply' => true])->assertExitCode(0);
        Carbon::setTestNow($now->copy()->addSeconds(2));
        $tier = \Modules\AgencyApp\Entities\Target::currentLadder()->first();
        $amounts = \Modules\AgencyApp\Services\Earnings\TierAmounts::of($tier);
        $policy = \Modules\Targets\Entities\UnitTargetPolicy::inForceAt();
        fwrite(STDERR, "\n[E] tier=" . json_encode($amounts) . ' hours/days=' . $tier->hours . '/' . $tier->days . ' policy=' . json_encode($policy->only(['id', 'unit_amount', 'agency_amount', 'bd_amount'])) . "\n");
        $this->assertSame(['host' => '70.0000', 'agency' => '10.0000', 'bd' => '5.0000'], $amounts);
        $this->assertSame([3, 2], [(int) $tier->hours, (int) $tier->days]);
        $this->assertSame(['1.0000', '0.1000', '0.0500'], [(string) $policy->unit_amount, (string) $policy->agency_amount, (string) $policy->bd_amount]);

        $gens2 = DB::table('target_generations')->count();
        $pol2 = DB::table('unit_target_policies')->count();
        $this->artisan('appgo:targets-usd-amounts', ['--apply' => true])->assertExitCode(0);
        $this->assertSame([$gens2, $pol2], [DB::table('target_generations')->count(), DB::table('unit_target_policies')->count()], 'second apply wrote again');
    }

    public function test_F_a_percent_row_written_with_no_rate_configured_freezes_amounts_at_the_fallback_rate(): void
    {
        foreach ([\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins'] as $key) {
            DB::table('settings')->where('key', $key)->delete();
            \Illuminate\Support\Facades\Cache::forget($key);
        }
        app()->forgetScopedInstances();
        $this->assertFalse(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::isTargetDiamondsPerUsdConfigured(), 'precondition: no rate');
        $this->ladder(100000, 70);
        $amounts = \Modules\AgencyApp\Services\Earnings\TierAmounts::of(\Modules\AgencyApp\Entities\Target::currentLadder()->first());
        fwrite(STDERR, "\n[F] no-rate percent row stored as " . json_encode($amounts) . "\n");
        $this->assertNull($amounts, 'a percent row written with no rate configured froze dollar amounts at the 1.0 fallback');
    }

    public function test_G_a_unit_price_more_than_five_times_away_needs_the_confirmation(): void
    {
        $this->ladder(100000);
        $this->policy(10000, '1.0000');
        $versions = DB::table('unit_target_policies')->count();

        // the version in force pays the host $1 a unit of 10,000; at 1,000 coins = $1 the unit is worth $10: the host's 100% is $10, x10
        $unit = fn (string $host, string $app) => ['unit' => ['diamonds' => '10000', 'host_percent' => $host, 'agency_percent' => '0', 'bd_percent' => '0', 'app_percent' => $app]];
        $this->submit('agency-target-units', $unit('100', '0'))->assertSessionHasErrors('confirm_big_change');
        $this->assertSame($versions, DB::table('unit_target_policies')->count(), 'a x10 unit price is not written without the confirmation');

        $this->submit('agency-target-units', $unit('100', '0') + ['confirm_big_change' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($versions + 1, DB::table('unit_target_policies')->count());
        $this->assertSame('10.0000', (string) \Modules\Targets\Entities\UnitTargetPolicy::inForceAt()->unit_amount);

        $this->submit('agency-target-units', $unit('90', '10'))->assertSessionHasNoErrors();
        $this->assertSame($versions + 2, DB::table('unit_target_policies')->count(), 'a small move needs no confirmation');
    }
}
