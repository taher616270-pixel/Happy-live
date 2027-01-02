<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Helpers\Common;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\Targets\Entities\UnitTargetSystemChange;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * SettleTargetSystemSwitch::settleTieredWindows() anchors its final tiered
 * pass at the WINDOW'S OWN END (AgencyTargetPeriod::boundsForMonth()), which
 * is almost always well AFTER the actual switch instant, since a switch
 * happens mid-month. A ladder edit landing in the gap between the switch
 * becoming live and this job actually running (a real, unbounded queued gap -
 * see TargetController::settleOpenWindowThenRun()'s own isUnit() gate for the
 * other half of this exact race) writes its new generation with
 * effective_from = now() (the owner's immediate-effect rule) - which is <=
 * windowEnd, so TargetGeneration::inForceIdAt(windowEnd) picks the BRAND NEW
 * ladder to settle a window that actually ran, and closed, entirely under the
 * OLD one.
 *
 * THE FIX: the anchor is capped at min(windowEnd, the switch's own
 * created_at) - never later than the instant this settlement is actually for.
 */
class SettleTargetSystemSwitchAnchorCapTest extends TestCase
{
    use PurgesTargetsTable;

    private User $host;
    private ?int $agencyId = null;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'target_generations', 'user_target_earnings', 'monthly_diamond_receives',
            'unit_target_system_changes',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $this->purgeTargetsTable();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        DB::table('user_target_earnings')->where('user_id', $this->host->id ?? 0)->delete();
        // The settlement now carries the window's unachieved diamonds into a unit counter: its rows go too.
        foreach (['unit_target_accruals', 'unit_target_payouts', 'unit_target_counters', 'unit_target_diamond_offsets', 'unit_target_returned_carries', 'wallet_logs', 'users_wallets'] as $table) {
            DB::table($table)->where('user_id', $this->host->id ?? 0)->delete();
        }
        DB::table('f_targets__switch_hosts')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('monthly_diamond_receives')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('unit_target_system_changes')->where('to_system', UnitTargetSystem::UNIT)->delete();
        DB::table('settings')->whereIn('key', [
            'diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins',
            UnitTargetSystem::SETTING_KEY,
        ])->delete();
        Cache::forget(Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        DB::table('users')->where('id', $this->host->id ?? 0)->delete();
        DB::table('agencies')->where('id', $this->agencyId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    public function test_a_ladder_edit_during_the_switch_race_does_not_reprice_the_settlement_100x(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', 'zones_coins' => '1000'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '1000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);

        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'QA-AG-' . uniqid(), 'app_owner_id' => null, 'type' => 1,
            'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->host = User::factory()->create(['agency_id' => $this->agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        // OLD ladder: 1000 diamonds, 10%.
        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 1000]);

        (new HostEarningsService($this->host))->calculateTarget();
        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4), 'precondition: $0.10 under the OLD ladder');

        // THE SWITCH TO UNIT, at this exact instant - inserted directly
        // (bypassing UnitTargetSystemChangeObserver's own afterCommit
        // dispatch) so this test controls exactly when
        // SettleTargetSystemSwitch runs relative to the race, instead of
        // QUEUE_CONNECTION=sync running it immediately and closing the race
        // window before this test can land an edit inside it.
        DB::table('settings')->updateOrInsert(
            ['key' => UnitTargetSystem::SETTING_KEY],
            ['value' => UnitTargetSystem::UNIT]
        );
        Cache::forget(Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        $switchInstant = Carbon::now()->copy();
        $changeId = DB::table('unit_target_system_changes')->insertGetId([
            'to_system' => UnitTargetSystem::UNIT,
            'created_at' => $switchInstant, 'updated_at' => $switchInstant,
        ]);

        // THE RACE: real time passes (the queued job has not run yet), and a
        // ladder edit lands - a brand new generation, effective NOW, pricing
        // the same 1000-diamond tier at 100% instead of 10%. This is exactly
        // what TargetController::settleOpenWindowThenRun()'s own isUnit()
        // gate leaves alone: the row itself is untouched (still open, still
        // $0.10), but a newer generation now exists.
        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 100, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now());

        $row->refresh();
        $this->assertSame(0, (int) $row->is_finished, 'precondition: the race left the row open, untouched, per the isUnit() gate');

        // NOW the queued settlement finally runs, well after the ladder
        // edit above - windowEnd (end of September) is far later than both
        // the switch and the edit.
        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        (new SettleTargetSystemSwitch($changeId))->handle(app(UnitTargetLedger::class));

        $row->refresh();
        $this->assertSame(1, (int) $row->is_finished, 'the window must be settled and closed by the switch');
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'THE FIX: still $0.10 under the OLD ladder that was actually live at the switch - never $10.00 from a generation written after it');
    }
}
