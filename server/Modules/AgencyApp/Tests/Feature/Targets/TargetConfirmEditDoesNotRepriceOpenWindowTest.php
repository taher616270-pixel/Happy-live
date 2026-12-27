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
 * THE NUMBER, for confirm() specifically - REWRITTEN A SECOND TIME for the
 * owner's FINAL rule (fifth adversarial review, third pass, 2026-09-24): a
 * ladder-change closure is PERMANENT, and the diamond counter resets to
 * zero for target purposes (TargetLadderDiamondOffset). The coordinator's
 * exact repro: a host with 3000 diamonds, the tier they already matched has
 * its OWN diamond threshold edited 1000 -> 2500 - salary must read $0.10
 * (what was already earned under the OLD 1000-diamond tier), never $0.00,
 * and - unlike the previous "reopen and reprice fresh" design this test
 * used to prove - it must STAY $0.10: the same 3000 diamonds must never be
 * priced against the edited 2500-diamond tier too, because the counter that
 * would have to clear it has already been reset to zero by the very edit
 * that produced the $0.10.
 */
class TargetConfirmEditDoesNotRepriceOpenWindowTest extends AgencyRegressionTestCase
{
    use PurgesTargetsTable;
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use ProvisionsAdminRbac;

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

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private User $host;

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_confirmreprice_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 confirm reprice',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_a_host_already_priced_this_window_stays_at_010_not_000_when_the_tiers_own_threshold_is_edited(): void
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

        // OLD ladder: one tier at 1000 diamonds, 10%.
        $g1 = TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());
        $tier = $g1->tiers()->first();

        // THE COORDINATOR'S EXACT NUMBER: a host with 3000 diamonds.
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $rowId = $row->id;
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'precondition: priced by the 10%-tier live before the edit (1000 diamonds -> $1, 10% -> $0.10)');

        // THE EXACT EDIT: the tier's OWN diamond threshold moves 1000 -> 2500,
        // usd% unchanged - isolates the threshold change as the only variable.
        // the agencies split, card 6: the edit is saved on the target page (the old pending edit + Confirm are gone with TargetController)

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->editLevelOnTheTargetPage($admin, 1000, [2500, self::oldPercentInDollars(2500, 10), self::oldPercentInDollars(2500, 20)])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, TargetGeneration::query()->count(), 'the edit was written as a second generation');

        // THE NUMBER: immediately after confirming, before any further sweep,
        // the window is CLOSED under the OLD 1000-diamond tier and reads
        // $0.10 - NEVER $0.00. This is the exact number the coordinator's
        // repro measured going to zero under the old (ProcessTargetDiamonds-
        // consumption-based) design.
        $row->refresh();
        $this->assertSame($rowId, $row->id);
        $this->assertSame(1, (int) $row->is_finished, 'the window must be closed under the OLD ladder, not left open');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, $row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4),
            'THE NUMBER: $0.10, not $0.00 - the diamonds already banked under the OLD 1000-diamond tier are never lost');

        // THE RAW COUNTER IS NEVER TOUCHED.
        $rawCounter = (float) DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)->value('monthly_diamond_received');
        $this->assertSame(0, bccomp((string) $rawCounter, '3000', 4),
            'the raw counter every other feature reads must stay exactly what it always was');

        // PERMANENT: the next scheduled sweep (the real production path -
        // dirty-bit filtered) must not touch this host at all and must
        // never price the same 3000 diamonds against the edited 2500-diamond
        // tier - the counter reset already accounted for every one of them.
        \Illuminate\Support\Facades\Artisan::call('users:update-salaries');

        $row->refresh();
        $this->assertSame($rowId, $row->id);
        $this->assertSame(1, (int) $row->is_finished, 'THE FIX: never reopened');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, $row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4));

        $totalThisWindow = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
        $this->assertSame(0, bccomp((string) $totalThisWindow, '0.10', 4),
            'THE NUMBER: total credited for this host, this window, stays exactly $0.10 - never $0.00, never repriced upward either');
    }
}
