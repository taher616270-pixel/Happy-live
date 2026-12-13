<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\TargetLadderDiamondOffset;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#126: HostEarningsService::updateSalaries()
 * writes user_target (user_obtain/agency_obtain), which three DB triggers
 * sum into agencies.target_usd - the figure the Salaries screen pays off.
 * user_target_earnings (the real, wallet-crediting figure) has always been
 * protected by neverBelowWhatWasAlreadyPaid(): a reopened, repriced row can
 * never walk it below what was already paid. upsertUserTarget() had no such
 * floor at all - a plain updateOrCreate() - so a reopen that reprices onto a
 * LOWER tier (net diamonds consumed by an offset, raw counter unchanged; see
 * FloorGuardsRawDiamondsNotOffsetConsumedTest for why that is not a genuine
 * fall) could write a LOWER agency_obtain than user_target_earnings.agency_earning_usd
 * held for the exact same row, and the trigger would drop
 * agencies.target_usd below what was already, genuinely, paid.
 *
 * The floor mirrors user_target_earnings' own (already-made) decision - gated on
 * the identical diamondsGenuinelyFell() check - never re-decides it, and
 * never applies to updateProgressOnly() (the daily-report preview, which
 * must always show the live, true figure).
 */
class UserTargetNeverBelowAlreadyPaidTest extends TestCase
{
    use PurgesTargetsTable;

    private ?int $agencyId = null;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        // The agencies.target_usd trigger evaluates MySQL's own CURDATE(),
        // which runs on this server's SYSTEM timezone (measured: @@session.
        // time_zone = SYSTEM) - NOT the app's configured UTC
        // (config('app.timezone')). Carbon::now() in the app is genuinely
        // UTC; for however many hours those two clocks disagree on which
        // calendar day it is (up to the full zone offset, worse around any
        // midnight), a window built from the app's "today" and the
        // trigger's own CURDATE() land on different dates and the trigger
        // excludes the row. Pinning Carbon's test time to MySQL's own
        // CURDATE() makes every window this test builds agree with the
        // trigger regardless of either machine's real clock or timezone.
        $mysqlToday = DB::selectOne('SELECT CURDATE() AS d')->d;
        Carbon::setTestNow(Carbon::parse($mysqlToday . ' 12:00:00', 'UTC'));

        foreach ([
            'targets', 'target_generations', 'admin_users', 'admin_role_users',
            'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'target_ladder_diamond_offsets', 'agencies',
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
        DB::table('user_target')->where('user_id', $this->host->id ?? 0)->delete();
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
            'name' => 'QA-126-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->agencyId;
    }

    /** Two tiers, same percentages (10% host / 20% agency) at 1000 and 3000 diamonds. */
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

        TargetGeneration::startNew([
            ['diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
                'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10],
            ['diamonds' => 3000, 'usd' => 10, 'hours' => 0, 'days' => 0,
                'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10],
        ], Carbon::now()->subHour());
    }

    private function setCounter(int $diamonds): void
    {
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => $diamonds]);
    }

    private function joinAgency(): void
    {
        $agencyId = $this->insertAgency();
        $this->host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);
    }

    /**
     * Pays the $0.30/$0.60 tier, closes the row (agency-change reopen
     * precondition), then consumes net diamonds down to the LOWER tier via
     * an offset - raw stays untouched, so this is a policy repricing, not a
     * genuine fall (see diamondsGenuinelyFell()).
     */
    private function payThenRepriceOntoALowerTier(): UserTargetEarning
    {
        $this->setCounter(3000);
        (new HostEarningsService($this->host))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->firstOrFail();
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.30', 4), 'precondition: 3000-diamond tier paid $0.30');
        $this->assertSame(0, bccomp((string) $row->agency_earning_usd, '0.60', 4), 'precondition: agency share $0.60');

        UserTargetEarning::query()->whereKey($row->id)->update([
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
        ]);

        // Net -> 3000 - 1500 = 1500 (matches the 1000-diamond tier, $0.10 /
        // $0.20). Raw (monthly_diamond_receives) is untouched at 3000.
        TargetLadderDiamondOffset::add($this->host->id, $this->agencyId, Carbon::now()->format('Y-m-d'), 1500);

        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        return $row->fresh();
    }

    /** Requirement 1: agencies.target_usd never drops below what was already paid. */
    public function test_target_usd_does_not_fall_below_what_was_already_paid_after_a_reopen_reprices_lower(): void
    {
        $this->seedSettingsAndLadder();
        $this->joinAgency();

        $reopened = $this->payThenRepriceOntoALowerTier();

        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0.30', 4),
            'user_target_earnings: already-established floor must still hold');
        $this->assertSame(0, bccomp((string) $reopened->agency_earning_usd, '0.60', 4));

        $userTargetRow = UserTarget::query()
            ->where('user_id', $this->host->id)
            ->where('period_start', Carbon::now()->startOfMonth()->format('Y-m-d'))
            ->firstOrFail();

        $this->assertSame(0, bccomp((string) $userTargetRow->user_obtain, '0.30', 4),
            'THE FIX voice-room/meow-live-backend#126: user_target.user_obtain must never fall below '
            . 'what user_target_earnings already paid for this exact row.');
        $this->assertSame(0, bccomp((string) $userTargetRow->agency_obtain, '0.60', 4),
            'THE FIX: agency_obtain likewise - this is the figure the trigger sums into agencies.target_usd.');

        $agencyTargetUsd = (float) DB::table('agencies')->where('id', $this->agencyId)->value('target_usd');
        $this->assertSame(0, bccomp((string) $agencyTargetUsd, '0.60', 4),
            'Requirement 3: the live trigger sums user_target correctly, and the floored figure carries '
            . 'through to agencies.target_usd exactly as it does for a single, unrepriced row.');
    }

    /** Requirement 2: updateProgressOnly() must keep showing the true, unfloored figure. */
    public function test_update_progress_only_still_shows_the_true_unfloored_figure(): void
    {
        $this->seedSettingsAndLadder();
        $this->joinAgency();

        $this->payThenRepriceOntoALowerTier();

        // The floored write above put $0.60 in user_target for this window.
        $before = UserTarget::query()
            ->where('user_id', $this->host->id)
            ->where('period_start', Carbon::now()->startOfMonth()->format('Y-m-d'))
            ->firstOrFail();
        $this->assertSame(0, bccomp((string) $before->agency_obtain, '0.60', 4), 'precondition: floored value is in place');

        // updateProgressOnly() must overwrite it with the TRUE current figure
        // ($0.20, the 1000-diamond tier's agency share) - never the floor.
        (new HostEarningsService($this->host->fresh()))->updateProgressOnly();

        $after = UserTarget::query()
            ->where('user_id', $this->host->id)
            ->where('period_start', Carbon::now()->startOfMonth()->format('Y-m-d'))
            ->firstOrFail();

        $this->assertSame(0, bccomp((string) $after->agency_obtain, '0.20', 4),
            'voice-room/meow-live-backend#126, requirement 2: updateProgressOnly() must never be floored - '
            . 'it must always show the true, live figure, even lower than what updateSalaries() just floored.');
        $this->assertSame(0, bccomp((string) $after->user_obtain, '0.10', 4));
    }

    /** Requirement 3, isolated: a single unrepriced row's trigger sum is unaffected by the floor code path. */
    public function test_a_single_unrepriced_row_still_sums_correctly_through_the_trigger(): void
    {
        $this->seedSettingsAndLadder();
        $this->joinAgency();

        $this->setCounter(3000);
        (new HostEarningsService($this->host))->calculateTarget();

        $agencyTargetUsd = (float) DB::table('agencies')->where('id', $this->agencyId)->value('target_usd');
        $this->assertSame(0, bccomp((string) $agencyTargetUsd, '0.60', 4),
            'a normal, non-reopened pass (floor is a 0.0 no-op, nothing paid yet) sums exactly as before.');
    }
}
