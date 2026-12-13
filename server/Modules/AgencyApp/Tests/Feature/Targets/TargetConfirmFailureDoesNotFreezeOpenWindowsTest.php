<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Helpers\Common;
use App\Models\Admin;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * CRITICAL, fifth adversarial review, 2026-09-24.
 *
 * Three ordinary admin clicks, deterministic, no race required:
 *   1) edit a tier -> a pending TargetEdit
 *   2) add a brand new tier -> succeeds, mints new row ids for the WHOLE
 *      ladder (TargetGeneration::startNew()'s own contract), silently
 *      orphaning the pending edit from step 1 - no warning shown
 *   3) click Confirm Update -> applyPendingEditsAsNewGeneration() throws on
 *      the orphan guard
 *
 * Measured, before this fix: closeOpenTieredWindowsForLadderChange() had
 * already closed every open tiered window platform-wide as part of
 * settleOpenWindowThenRun(), and the throw from step 3 aborted the write
 * with NOTHING to undo the close - no new generation was ever written, so
 * the settings fingerprint UserEarningsTrait::calculateUserSalary() gates
 * its full reconciliation sweep on never changes, and a host who earns no
 * new diamonds is never revisited again. Frozen forever at whatever the row
 * held the instant of the failed confirm.
 *
 * THE FIX proven here: closeOpenTieredWindowsForLadderChange() and the
 * write it precedes are one transaction (settleOpenWindowThenRun()) - the
 * throw rolls back the close along with it. Not just a lock/gate proof: the
 * host's row must still be OPEN and at its PRE-failure number after the 500.
 */
class TargetConfirmFailureDoesNotFreezeOpenWindowsTest extends TestCase
{
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    private ?int $adminId = null;
    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'target_edits', 'admin_users', 'admin_role_users', 'user_target_earnings', 'monthly_diamond_receives'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        DB::table('target_edits')->delete();
        $this->purgeTargetsTable();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        DB::table('target_edits')->delete();
        DB::table('user_target_earnings')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('monthly_diamond_receives')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('settings')->whereIn('key', ['diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins'])->delete();
        DB::table('admin_role_users')->where('user_id', $this->adminId ?? 0)->delete();
        DB::table('admin_users')->where('id', $this->adminId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    /** Minimal local copy of RegressionTestCase::insertAgency() - plain Tests\TestCase has no access to it. */
    private function insertAgency(array $overrides = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name' => 'QA-AG-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    /** Minimal local copy of RegressionTestCase::makeUser(). */
    private function makeUser(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_confirmfail_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 confirm failure',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->adminId = $id;

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    /**
     * The transaction itself: the close of the open windows and the write that follows are one transaction in
     * LadderChangeSettlement::settleOpenWindowsThenRun() - the sequence the target page saves through (the agencies split, card 6:
     * it was TargetController::settleOpenWindowThenRun(), driven by reflection; TargetController's orphaned-Confirm test is gone with its
     * pending edits). A write that fails after the close undoes the close: the host's row is still OPEN at its number.
     */
    public function test_the_transaction_rolls_back_the_close_when_the_write_fails_after_it(): void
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

        $agencyId = $this->insertAgency(['status' => 1]);
        $this->host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $rowId = $row->id;
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4));

        $generationsBefore = TargetGeneration::query()->count();

        // the write that follows the close fails (a refusal inside the transaction, the way the old Confirm's orphan check did)
        $threw = null;
        try {
            \Modules\AgencyApp\Services\Earnings\LadderChangeSettlement::settleOpenWindowsThenRun(function () {
                throw new \RuntimeException('QA: the write after the close fails');
            });
        } catch (\Throwable $e) {
            $threw = $e;
        }

        $this->assertNotNull($threw, 'precondition: the write must actually have thrown');
        $this->assertSame($generationsBefore, TargetGeneration::query()->count(),
            'no new generation must have been written');

        $row->refresh();
        $this->assertSame($rowId, $row->id);
        $this->assertSame(0, (int) $row->is_finished,
            'THE TRANSACTION: a write that fails AFTER the close must undo the close, not leave the window closed forever');
        $this->assertNull($row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4));
    }
}
