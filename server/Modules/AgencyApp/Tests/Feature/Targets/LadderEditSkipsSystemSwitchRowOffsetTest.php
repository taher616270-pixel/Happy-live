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
 * MEASURED (item 1 of the coordinator's tasking, 2026-09-24): a UserTargetEarning
 * row that is already is_finished = 1, closed_by = system_switch when a
 * ladder edit lands in the SAME window is invisible to
 * TargetController::closeOpenTieredWindowsForLadderChange()'s $affectedHosts
 * SELECT (only is_finished = 0, agency_change, reopened are widened - see
 * CRITICAL-1's own docblock, which reports this exact gap as measured-but-
 * unresolved on a client: 14 system_switch rows this month).
 *
 * WHY THIS IS A REAL, NOT THEORETICAL, GAP: system_switch rows ARE
 * reopenable (HostEarningsService::reopenableClosedRow() lists
 * CLOSED_BY_SYSTEM_SWITCH explicitly). When one reopens, pricing goes
 * through HostEarningsService::netDiamondsForWindow(), which prices
 * `$received - TargetLadderDiamondOffset::between(...)`. A ladder edit that
 * skipped this host leaves that offset at zero, so the reopen re-prices the
 * SAME diamonds the system-switch settlement already paid for, under
 * whatever ladder is live NOW - the identical "$0.10 -> $0.75" shape
 * CRITICAL-1 fixed for agency_change/reopened rows, reproduced here on a
 * system_switch row instead.
 */
class LadderEditSkipsSystemSwitchRowOffsetTest extends TestCase
{
    use PurgesTargetsTable;
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use ProvisionsAdminRbac;

    private ?int $adminId = null;
    private ?int $agencyId = null;
    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'null']);

        foreach ([
            'targets', 'target_generations', 'target_edits', 'admin_users', 'admin_role_users',
            'user_target_earnings', 'monthly_diamond_receives', 'target_ladder_diamond_offsets', 'gift_logs',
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
        DB::table('unit_target_diamond_offsets')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('gift_logs')->where('receiver_id', $this->host->id ?? 0)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id ?? 0)->delete();
        DB::table('settings')->whereIn('key', [
            'diamonds', 'hours', 'days', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'zones_coins',
            \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY,
            \Modules\Targets\Services\Earnings\UnitTargetSystem::SETTING_KEY,
        ])->delete();
        Cache::forget(\Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY);
        Cache::forget(\App\Helpers\Common::settingCacheKey(\Modules\Targets\Services\Earnings\UnitTargetSystem::SETTING_KEY));
        DB::table('admin_role_users')->where('user_id', $this->adminId ?? 0)->delete();
        DB::table('admin_users')->where('id', $this->adminId ?? 0)->delete();
        DB::table('users')->where('id', $this->host->id ?? 0)->delete();
        DB::table('agencies')->where('id', $this->agencyId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function insertAgency(array $overrides = []): int
    {
        $this->agencyId = DB::table('agencies')->insertGetId(array_merge([
            'name' => 'QA-AG-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        return $this->agencyId;
    }

    private function makeUser(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_switchgap_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 system-switch gap',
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

    public function test_ladder_edit_leaves_a_system_switch_closed_row_unoffset_and_it_reprices_on_reopen(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        $this->seedCommonSettings();

        $agencyId = $this->insertAgency(['status' => 1]);
        $this->host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        // OLD ladder: 1000 diamonds -> $0.10.
        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host))->calculateTarget();

        $openRow = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->firstOrFail();
        $this->assertSame(0, bccomp((string) $openRow->earning_usd, '0.10', 4), 'precondition');

        // SIMULATE the tiered -> unit -> tiered round trip
        // (SettleTargetSystemSwitch) that already priced and closed this
        // exact row under the OLD ladder, the same way #154's own mechanism
        // does it - by direct write, since building the full unit-system
        // round trip through the queue is a separate, already-covered path
        // (UnitTargetConcurrencyTest) and is not what this test measures.
        UserTargetEarning::query()->whereKey($openRow->id)->update([
            'is_finished' => 1,
            'closed_by' => UserTargetEarning::CLOSED_BY_SYSTEM_SWITCH,
        ]);

        // ADMIN EDITS THE LADDER while this system_switch row sits closed in
        // the SAME window - 1000 diamonds now pays $0.75 instead of $0.10.
        // the agencies split, card 6: the edit is saved on the target page (the old pending edit + Confirm are gone with TargetController)

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->editLevelOnTheTargetPage($admin, 1000, [null, self::oldPercentInDollars(1000, 75), self::oldPercentInDollars(1000, 20)])->assertRedirect()->assertSessionHasNoErrors();

        // THE MEASURED GAP: no offset was written for this host, because
        // $affectedHosts never saw the system_switch row.
        $offsetTotal = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetTotal, '3000', 4),
            'FIX TARGET: the ladder edit must offset the diamonds a system_switch row already priced, '
            . 'exactly like it already does for agency_change/reopened rows - expected offset 3000, not 0');

        // THE HOST EARNS 3000 GENUINELY NEW DIAMONDS under the new ladder -
        // raw counter 3000 -> 6000. netDiamondsForWindow() is the ONE shared
        // figure the engine (and every host-facing screen) prices from - it
        // must see exactly the 3000 NEW diamonds, never the un-offset 6000
        // that would silently fold the already-settled 3000 back in.
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 6000]);
        $this->host->refresh();

        $net = HostEarningsService::netDiamondsForWindow(
            $this->host, \Modules\AgencyApp\Support\TargetPeriod::MONTHLY,
            (int) Carbon::now()->month, (int) Carbon::now()->year,
            Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()
        );
        $this->assertSame(0, bccomp((string) $net, '3000', 4),
            'FIX TARGET: the engine must price only the 3000 NEW diamonds (6000 raw - 3000 already offset), '
            . 'never the un-offset 6000 - without this fix the system_switch row never got an offset, so '
            . 'this figure comes back 6000 and folds the already-settled diamonds back into the count');

        (new HostEarningsService($this->host))->calculateTarget();

        $reopened = UserTargetEarning::query()->whereKey($openRow->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $reopened->earning_usd, '0.75', 4),
            'THE NUMBER: reopened under the new $0.75/1000 tier for the 3000 NEW diamonds only - not '
            . 'inflated further by re-counting the 3000 the system_switch settlement already paid $0.10 for');
    }
}
