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
use Tests\TestCase;

/**
 * MEASURED (coordinator's tasking item 2, 2026-09-24):
 * TargetLadderCounterReset::apply() used to flatten $affectedHosts - which
 * IS a list of (user_id, agency_id) pairs, exactly the (host, window) closed
 * by THIS edit - down to a bare user_id list, and both resetMonthly() and
 * resetSubMonthly() then filtered with `user_id IN (...)`, no agency_id at
 * all. A host with a monthly_diamond_receives row in a SECOND agency this
 * same month (an agency change mid-month, or a residual row from an earlier
 * membership) had that OTHER agency's diamonds offset too, even though this
 * ladder edit never closed - never even saw - that agency's window.
 *
 * This host was in Agency B first, earned 2000 diamonds there, cleared the
 * 1000-diamond tier for $0.10, and that row already settled and closed
 * (closed_by = target_consumed, NOT reopenable - excluded from
 * $affectedHosts by closeOpenTieredWindowsForLadderChange()'s own OR list).
 * He then moved to Agency A and earned 3000 diamonds there, still open. The
 * ladder edit closes ONLY the Agency A window - $affectedHosts is the single
 * pair (user, A). Agency B's already-settled 2000 diamonds must be left
 * exactly alone.
 */
class TargetLadderOffsetIsolatedToItsOwnAgencyPairTest extends TestCase
{
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    private ?int $adminId = null;
    private ?int $agencyAId = null;
    private ?int $agencyBId = null;
    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'null']);

        foreach ([
            'targets', 'target_generations', 'target_edits', 'admin_users', 'admin_role_users',
            'user_target_earnings', 'monthly_diamond_receives', 'target_ladder_diamond_offsets',
        ] as $t) {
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
        DB::table('target_ladder_diamond_offsets')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('settings')->whereIn('key', ['diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins'])->delete();
        DB::table('admin_role_users')->where('user_id', $this->adminId ?? 0)->delete();
        DB::table('admin_users')->where('id', $this->adminId ?? 0)->delete();
        DB::table('users')->where('id', $this->host->id ?? 0)->delete();
        DB::table('agencies')->whereIn('id', array_filter([$this->agencyAId, $this->agencyBId]))->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function insertAgency(): int
    {
        return DB::table('agencies')->insertGetId([
            'name' => 'QA-PAIR-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_pairoffset_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 pair offset isolation',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->adminId = $id;

        $roleId = $this->adminRoleId($roleSlug);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);

        $hasWildcard = DB::table('admin_role_permissions')
            ->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();

        if (!$hasWildcard) {
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::findOrFail($id);
    }

    private function seedCommonSettings(): void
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
    }

    public function test_a_ladder_edit_never_offsets_a_second_agencys_already_settled_window(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        $this->seedCommonSettings();

        $this->agencyAId = $this->insertAgency();
        $this->agencyBId = $this->insertAgency();

        // Starts in AGENCY B, earns 2000, clears the 1000-diamond tier -
        // $0.10 - and that window is FULLY SETTLED (not reopenable: neither
        // is_finished = 0 nor a reopenable closed_by).
        $this->host = User::factory()->create(['agency_id' => $this->agencyBId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $this->agencyBId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyBId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 2000]);

        (new HostEarningsService($this->host))->calculateTarget();

        $agencyBRow = UserTargetEarning::query()
            ->where('user_id', $this->host->id)->where('user_agency_id', $this->agencyBId)->sole();
        $this->assertSame(0, bccomp((string) $agencyBRow->earning_usd, '0.10', 4), 'precondition: agency B paid $0.10');

        UserTargetEarning::query()->whereKey($agencyBRow->id)->update([
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_TARGET_CONSUMED,
        ]);

        // MOVES TO AGENCY A, earns 3000 there - a separate, still-open window.
        $this->host->update(['agency_id' => $this->agencyAId]);
        UsersJoinedAgency::create([
            'agency_id' => $this->agencyAId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now(),
        ]);

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyAId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $agencyARow = UserTargetEarning::query()
            ->where('user_id', $this->host->id)->where('user_agency_id', $this->agencyAId)->where('is_finished', 0)->sole();
        $this->assertSame(0, bccomp((string) $agencyARow->earning_usd, '0.10', 4), 'precondition: agency A also paid $0.10, still open');

        // THE LADDER EDIT: closes ONLY agency A's window - $affectedHosts
        // must be the single pair (host, A), never (host, B) too.
        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 5000, self::oldPercentInDollars(5000, 50), self::oldPercentInDollars(5000, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $offsetForA = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->where('agency_id', $this->agencyAId)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetForA, '3000', 4),
            'agency A, the window this edit actually closed, must get its full 3000 offset');

        $offsetForB = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->where('agency_id', $this->agencyBId)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetForB, '0', 4),
            'THE FIX: agency B, already settled and never touched by this edit, must get ZERO offset - '
            . 'a bare user_id filter would have offset its 2000 diamonds too, for no reason connected to this edit');

        // Agency B's settled earning_usd itself must not move either.
        $agencyBRow->refresh();
        $this->assertSame(0, bccomp((string) $agencyBRow->earning_usd, '0.10', 4),
            'agency B\'s already-paid $0.10 must stay exactly where it was');
    }
}
