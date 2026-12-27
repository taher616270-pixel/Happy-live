<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\TargetLadderDiamondOffset;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * HostEarningsService::floorUnlessDiamondsFell() used to decide "did this
 * host's diamonds really fall" by comparing $month_received - which is NET of
 * TargetLadderDiamondOffset/UnitTargetDiamondOffset (netDiamondsForWindow())
 * - against $row->achieved_diamond, itself the SAME net figure from the last
 * pass. An offset that consumes a window's diamonds down to zero between two
 * passes reads there exactly like the diamonds themselves vanishing, even
 * though the host's raw counter (monthly_diamond_receives) never moved - and
 * the un-guarded branch walked an already-paid earning_usd straight to $0.00.
 * This is the exact $0.00 an earlier review flagged as "a refund posted to
 * the wallet" and was actually this.
 *
 * The fix compares the RAW counter (HostEarningsService::rawReceivedForWindow(),
 * BEFORE either offset) pass-to-pass instead, via the new
 * user_target_earnings.raw_diamond_received column. Both directions are pinned
 * here: an offset consuming the window must NOT erase what was already paid,
 * and a genuine drop in the raw counter must still be allowed to zero it -
 * the quiet branch's whole reason to exist (SalaryQuietWindowDoesNotErase
 * AnEarnedWindowTest).
 */
class FloorGuardsRawDiamondsNotOffsetConsumedTest extends TestCase
{
    use PurgesTargetsTable;

    private ?int $agencyId = null;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'target_generations', 'admin_users', 'admin_role_users',
            'user_target_earnings', 'monthly_diamond_receives', 'target_ladder_diamond_offsets',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        if (!Schema::hasColumn('user_target_earnings', 'raw_diamond_received')) {
            $this->markTestSkipped('user_target_earnings.raw_diamond_received missing - run the migration.');
        }

        $this->purgeTargetsTable();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        DB::table('user_target_earnings')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('monthly_diamond_receives')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('target_ladder_diamond_offsets')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('settings')->whereIn('key', ['diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins'])->delete();
        Cache::forget('host_agency');
        DB::table('users')->where('id', $this->host->id ?? 0)->delete();
        DB::table('agencies')->where('id', $this->agencyId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function insertAgency(): int
    {
        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'QA-FLOOR-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->agencyId;
    }

    private function seedSettingsAndLadder(): void
    {
        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', 'zones_coins' => '1000'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '1000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);

        // One tier: 1000 diamonds -> $0.10.
        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());
    }

    private function setCounter(int $diamonds): void
    {
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => $diamonds]);
    }

    public function test_an_offset_that_consumes_the_window_does_not_erase_the_already_paid_sallary(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 24, 12, 0, 0, 'UTC'));
        $this->seedSettingsAndLadder();

        $agencyId = $this->insertAgency();
        $this->host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        $this->setCounter(3000);
        (new HostEarningsService($this->host))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->firstOrFail();
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4), 'precondition: 1000-diamond tier paid $0.10');
        $this->assertSame(0, bccomp((string) $row->raw_diamond_received, '3000', 4), 'precondition: raw baseline recorded');

        // Simulate the host leaving the agency: the row closes, reopenable.
        UserTargetEarning::query()->whereKey($row->id)->update([
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
        ]);

        // A ladder-change offset consumes the ENTIRE window's diamonds - the
        // raw counter (monthly_diamond_receives) is untouched at 3000.
        TargetLadderDiamondOffset::add($this->host->id, $agencyId, Carbon::now()->format('Y-m-d'), 3000);

        $net = HostEarningsService::netDiamondsForWindow(
            $this->host->fresh(), \Modules\AgencyApp\Support\TargetPeriod::MONTHLY,
            (int) Carbon::now()->month, (int) Carbon::now()->year,
            Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()
        );
        $this->assertSame(0, bccomp((string) $net, '0', 4), 'precondition: the offset reads net diamonds down to zero');

        // The host rejoins (or any later pass reopens the closed row).
        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $reopened = UserTargetEarning::query()->whereKey($row->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0.10', 4),
            'THE FIX: an offset consuming the window must never erase the $0.10 already paid - '
            . 'the raw counter never fell, only the net figure the offset produces did');
        $this->assertSame(0, bccomp((string) $reopened->agency_earning_usd, '0.20', 4),
            'the agency share must hold too - the whole row, not just the host column');
    }

    public function test_a_genuine_drop_in_the_raw_counter_is_still_allowed_to_zero_the_row(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 24, 12, 0, 0, 'UTC'));
        $this->seedSettingsAndLadder();

        $agencyId = $this->insertAgency();
        $this->host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        $this->setCounter(3000);
        (new HostEarningsService($this->host))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->firstOrFail();
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4), 'precondition: 1000-diamond tier paid $0.10');

        UserTargetEarning::query()->whereKey($row->id)->update([
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
        ]);

        // NO offset this time - the raw counter itself is revised down, a
        // real fact changing (a reversed gift, a corrected count), no offset
        // involved.
        $this->setCounter(0);

        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $reopened = UserTargetEarning::query()->whereKey($row->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0', 4),
            'A genuine drop in the raw counter (no offset involved) must still be allowed to zero the row - '
            . 'the floor must not strand a real correction behind a guard meant for offset artifacts');
    }

    /**
     * voice-room/meow-live-backend#90: TargetLadderDiamondOffset::add() only
     * ever grows. A ladder edit records offset = raw diamonds at that
     * instant (here: 3000), correctly zeroing the window. If the raw
     * counter later FALLS (this test simulates it directly, the same way
     * the sibling test above simulates "a genuine drop") - the offset stays
     * at 3000 regardless - net = raw - offset goes negative and the floor
     * hides it silently. Before this fix, nothing anywhere recorded that
     * this host was under-priced by exactly the drop for the rest of the
     * window.
     *
     * RED before the fix: Log::error is never called - the negative net is
     * floored to 0.0 with no trace. Green after: the exact figures
     * (received, both offsets, net before the floor) are logged the moment
     * netDiamondsForWindow() computes them, not left for someone to notice
     * the host was shorted.
     */
    public function test_a_raw_counter_drop_below_an_existing_ladder_offset_is_logged_not_silent(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 24, 12, 0, 0, 'UTC'));
        $this->seedSettingsAndLadder();

        $agencyId = $this->insertAgency();
        $this->host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        $this->setCounter(3000);

        // Ladder edit: offset = raw diamonds at that instant. remaining = 0,
        // exactly the issue's own worked example.
        TargetLadderDiamondOffset::add($this->host->id, $agencyId, Carbon::now()->format('Y-m-d'), 3000);

        // A 500-diamond gift reversed afterward (or any other cause that
        // revises the raw counter down): raw = 2500, offset stays at 3000.
        $this->setCounter(2500);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function ($message, array $context) {
                return $message === 'target_ladder_offset.negative_remaining_floored'
                    && (int) $context['user_id'] === $this->host->id
                    && $context['received'] === 2500.0
                    && $context['already_offset_by_ladder_change'] === 3000.0
                    && $context['net_before_floor'] === -500.0;
            });

        $net = HostEarningsService::netDiamondsForWindow(
            $this->host->fresh(), \Modules\AgencyApp\Support\TargetPeriod::MONTHLY,
            (int) Carbon::now()->month, (int) Carbon::now()->year,
            Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()
        );

        $this->assertSame(0, bccomp((string) $net, '0', 4), 'the floor itself is unchanged - still zero, never negative');
    }
}
