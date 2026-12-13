<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Helpers\Common;
use App\Models\Admin;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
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
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * THE NUMBER, not the gate (third review), REWRITTEN TWICE - first for the
 * "immediate effect + reopen" design (fifth review, second pass), now for
 * the owner's FINAL rule (fifth review, third pass, 2026-09-24): a closed
 * ladder-change row is PERMANENT, never reopened, and the diamond counter
 * itself resets to zero for target purposes
 * (TargetController::resetTargetDiamondCounterForLadderChange(),
 * TargetLadderDiamondOffset) - "الفترة الحالية تتقفل وكل واحد ياخد نصيبه
 * زي ما هو... ومن لحظة تفعيل فترة جديدة، الحساب يبدأ من الصفر".
 *
 * THE NUMBER pinned: $0.10 is a permanent, frozen fact the instant the tier
 * is added - and it STAYS $0.10, forever, for as long as this host earns no
 * new diamonds. No reopen, no fresh recompute against the new 2500-diamond
 * tier using the SAME 3000 diamonds - that would be pricing the same
 * diamonds twice under two different ladders, exactly what the owner's rule
 * exists to stop. The raw counter (monthly_diamond_receives) is asserted
 * untouched throughout - only the target computation resets, never the
 * host's real diamond count every other feature reads.
 */
class TargetAddNewTierDoesNotRepriceOpenWindowTest extends AgencyRegressionTestCase
{
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'admin_users', 'admin_role_users', 'user_target_earnings', 'monthly_diamond_receives'] as $t) {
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
        DB::table('monthly_diamond_receives')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('settings')->whereIn('key', ['diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins'])->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private User $host;

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_reprice_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 reprice',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_a_host_already_priced_this_window_is_settled_and_closed_before_a_new_tier_prices_forward(): void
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

        // OLD ladder: one tier at 1000 diamonds, 10% - the only tier a host
        // with 3000 diamonds this month can match.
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
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'precondition: priced by the 10%-tier live before the add (1000 diamonds -> $1, 10% -> $0.10)');

        // ADD A NEW, CLOSER TIER: 2500 diamonds, 30%.
        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, TargetGeneration::query()->count(), 'the new tier was written as a second generation');

        // THE NUMBER: immediately after the add, the window is CLOSED and
        // $0.10 is a frozen, permanent fact - never zeroed, never repriced.
        $row->refresh();
        $this->assertSame(1, (int) $row->is_finished, 'the window must be closed under the OLD ladder, not left open');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, $row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'THE NUMBER: still $0.10, not zeroed and not repriced by the add itself');

        // THE RAW COUNTER IS NEVER TOUCHED - only the target computation's
        // own offset resets, never the host's real diamond count.
        $rawCounter = (float) DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)->value('monthly_diamond_received');
        $this->assertSame(0, bccomp((string) $rawCounter, '3000', 4),
            'the raw counter every other feature reads must stay exactly what it always was');

        // PERMANENT: the next scheduled sweep (the REAL production path -
        // dirty-bit filtered, exactly like a live 10-minute cron run - not a
        // direct HostEarningsService call, which would bypass that filter
        // entirely) must not touch this host at all: not dirty (no new
        // gift), and nothing left to reopen or "revisit" now that
        // reopenableClosedRow() no longer treats a ladder change as
        // reopenable. The counter reset means there is nothing left to
        // price even if it were revisited, so no new row is created either.
        \Illuminate\Support\Facades\Artisan::call('users:update-salaries');

        $row->refresh();
        $this->assertSame($rowId, $row->id);
        $this->assertSame(1, (int) $row->is_finished, 'THE FIX: never reopened - a ladder-change closure is the last word on this window');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, $row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'the closed row must still read exactly $0.10 - never repriced onto the new tier using the same diamonds');

        // A fresh, separate placeholder row for the reset window (0 diamonds
        // -> $0, since a real ladder write forces one full sweep pass
        // regardless of the dirty bit) is fine - it is not the closed row,
        // and it does not change what was already earned. What must never
        // happen is either of them showing anything other than 0 for it.
        $totalThisWindow = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
        $this->assertSame(0, bccomp((string) $totalThisWindow, '0.10', 4),
            'THE NUMBER: total credited for this host, this window, stays exactly $0.10 - never inflated by the new tier');
    }
}
