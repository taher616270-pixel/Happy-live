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
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Modules\AgencyApp\Tests\Support\RunsHistoricalMigrationOnNewNames;
use Tests\TestCase;

/**
 * FloorGuardsRawDiamondsNotOffsetConsumedTest pins the floor's raw-vs-raw
 * comparison for a row that was BORN with a baseline (every row created by
 * HostEarningsService after 2026_09_24_130000_add_raw_diamond_received_to_user
 * _sallaries writes raw_diamond_received on the same INSERT/UPDATE). This
 * test pins the other half: a row whose raw_diamond_received was NULL - a
 * real pre-existing row, exactly what every install carried before
 * that migration's backfill - measured 2026-09-24 at about $2,101 open on one client
 * alone, behind three open period_type=unit rows and six live offset rows.
 *
 * Both halves are pinned in the SAME test so removing the migration's
 * backfill turns this red without touching floorUnlessDiamondsFell() itself:
 * test_a_still_null_baseline_lets_the_offset_erase_the_paid_sallary proves
 * the fallback this migration exists to close is real (NULL -> the old
 * achieved-vs-achieved comparison an offset defeats), and
 * test_the_migrations_backfill_closes_that_gap proves running the migration's
 * backfill on that exact row - not recreating it, not waiting for the next
 * natural recompute - closes it.
 */
class LegacyNullBaselineIsBackfilledBeforeOffsetConsumesWindowTest extends TestCase
{
    use PurgesTargetsTable;
    use RunsHistoricalMigrationOnNewNames;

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
            'name' => 'QA-LEGACY-FLOOR-' . uniqid(),
            'app_owner_id' => null, 'type' => 1, 'is_frozen' => 0,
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

    /**
     * Builds a paid, closed, reopenable row whose raw_diamond_received is
     * forced back to NULL - the exact shape of a pre-migration production
     * row - with an offset already sitting on top of it ready to drain the
     * window to zero the moment the row is next recomputed.
     */
    private function buildLegacyRowWithPendingOffset(): UserTargetEarning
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

        // Force the row back to the pre-migration shape: no raw baseline.
        UserTargetEarning::query()->whereKey($row->id)->update([
            'raw_diamond_received' => null,
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
        ]);

        // A ladder-change offset drains the whole window - the raw counter
        // (monthly_diamond_receives) never moves off 3000.
        TargetLadderDiamondOffset::add($this->host->id, $agencyId, Carbon::now()->format('Y-m-d'), 3000);

        return $row->fresh();
    }

    public function test_a_still_null_baseline_lets_the_offset_erase_the_paid_sallary(): void
    {
        $row = $this->buildLegacyRowWithPendingOffset();
        $this->assertNull($row->raw_diamond_received, 'precondition: the row is left in the pre-migration NULL shape');

        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $reopened = UserTargetEarning::query()->whereKey($row->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0', 4),
            'THE GAP THIS MIGRATION CLOSES: a row still carrying a NULL raw_diamond_received falls back to '
            . 'the achieved-vs-achieved comparison, and an offset that drains the window to zero erases the '
            . 'already-paid $0.10 exactly like a genuine drop would - this is the live exposure on a client.');
    }

    public function test_the_migrations_backfill_closes_that_gap(): void
    {
        $row = $this->buildLegacyRowWithPendingOffset();

        $this->historicalMigrationOnNewNames('2026_09_24_130000_add_raw_diamond_received_to_user_sallaries')->up();

        $this->assertSame(0, bccomp((string) $row->fresh()->raw_diamond_received, '3000', 4),
            'the migration backfilled the raw baseline from achieved_diamond before the next recompute');

        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $reopened = UserTargetEarning::query()->whereKey($row->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0.10', 4),
            'THE FIX: once the migration backfills the baseline, the same offset-drained window no longer '
            . 'erases the $0.10 already paid - the raw counter never fell, only the net figure the offset '
            . 'produces did');
        $this->assertSame(0, bccomp((string) $reopened->agency_earning_usd, '0.20', 4),
            'the agency share must hold too - the whole row, not just the host column');
    }
}
