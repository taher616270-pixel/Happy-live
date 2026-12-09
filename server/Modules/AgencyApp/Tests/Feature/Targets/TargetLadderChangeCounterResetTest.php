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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * The owner's FINAL rule, end to end (fifth adversarial review, third pass,
 * 2026-09-24): "المضيف كسب ٣٠٠٠ ماسة ⇒ ياخد الـ$0.10، والصف يتقفل نهائيًا ⇒
 * العدّاد يرجع صفر ⇒ السلّم الجديد يشتغل على الماس اللي يكسبه من دلوقتي بس."
 *
 * EVERY TEST HERE GOES THROUGH THE REAL HTTP ROUTES (targets / targets-
 * confirm), not a direct HostEarningsService/private-method call -
 * coordinator's explicit instruction: the transaction, the scoped close, the
 * index, and the diamond-counter offset all touch the SAME path, and a
 * seventh-review finding on other work was two individually-correct fixes
 * that cancelled each other. Testing each piece in isolation would not have
 * caught that.
 *
 * PLAIN Tests\TestCase, NOT RegressionTestCase/DatabaseTransactions - kept as-is
 * (explicit cleanup in tearDown() instead, the same device already used by
 * DiscardThenConfirmDoesNotCorruptTheTransactionTest) even though the reason
 * it was first required no longer applies: the diamond-counter reset
 * (Modules\AgencyApp\Services\Earnings\TargetLadderCounterReset::apply()) now runs
 * SYNCHRONOUSLY inside the SAME transaction as the close and the ladder
 * write (ninth adversarial review, 2026-09-24, CRITICAL-A), never dispatched
 * or deferred, so it would in fact behave correctly under
 * DatabaseTransactions too. Not changed here to keep this diff scoped to
 * the fix itself.
 */
class TargetLadderChangeCounterResetTest extends TestCase
{
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    private ?int $adminId = null;
    private ?int $agencyId = null;
    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        // Queue guard (tenth adversarial review, 2026-09-24): phpunit.xml
        // pins QUEUE_CONNECTION=sync, so any dispatch()->afterCommit() this
        // class exercises runs inline in the same request and every
        // assertion below would still pass even if the counter reset were
        // deferred to a real queue - the exact regression a ninth-review
        // fix (moving TargetLadderCounterReset::apply() back to synchronous,
        // inside settleOpenWindowThenRun()'s own transaction) exists to
        // close. Forcing the null driver here means a dispatched-and-
        // deferred reset never runs at all during this test, so a
        // regression back to ->afterCommit() shows up as the exact "$0.10 ->
        // $0.85" non-settlement shape these tests assert against, not a
        // silent pass.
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
        // The raw delete above never reaches SettingObserver, so every slot
        // (bare, namespaced, ":absent") of every key it removed is forgotten
        // here - #387: a half-forget left the unit system reading as live.
        foreach (['diamonds', 'hours', 'days', 'zones_coins', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY] as $key) {
            Common::forgetSettingCaches($key);
        }
        Common::forgetSettingCaches(\Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY);
        // Moved here from the end of the unit-system-race test itself
        // (fifth adversarial review, fifth pass, 2026-09-24): a failed
        // assertion inside that test skipped its own inline cleanup and
        // left the unit system live for every test that ran after it in
        // the same process - tearDown() runs regardless of pass/fail, an
        // inline cleanup at the end of a test body does not.
        Common::forgetSettingCaches(\Modules\Targets\Services\Earnings\UnitTargetSystem::SETTING_KEY);
        DB::table('admin_role_users')->where('user_id', $this->adminId ?? 0)->delete();
        DB::table('admin_users')->where('id', $this->adminId ?? 0)->delete();
        DB::table('users')->where('id', $this->host->id ?? 0)->delete();
        DB::table('agencies')->where('id', $this->agencyId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    /** Minimal local copy of RegressionTestCase::insertAgency() - plain Tests\TestCase has no access to it. */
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

    /** Minimal local copy of RegressionTestCase::makeUser(). */
    private function makeUser(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    /**
     * Seeds the '*' wildcard permission on the role, not just the role
     * itself (HIGH-D, ninth adversarial review, 2026-09-24). Without it,
     * every /admin request in this file hits Encore's
     * Permission::check() -> Pjax::respond()'s 403 page, which calls a raw
     * exit() - killing the PHPUnit process itself mid-suite, with zero
     * assertions run and a zero exit code (a silent false-green, not a
     * failure PHPUnit ever reports). Measured on a clean clone: every test
     * in this class died this way before this seed was added, and the very
     * next chunk of the same run (whichever file happened to come after)
     * silently never executed either. Same device as
     * FormTemplateLocaleFallbackTest::loginAsCountryAccount() - reuse the
     * seeded admin_permissions row when migrations already shipped it,
     * insert only when absent, same for the role_permissions link.
     */
    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_counterreset_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 counter reset',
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
            Common::forgetSettingCaches($key);
        }
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '1000']);
        Common::forgetSettingCaches(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);
    }

    public function test_three_consecutive_edits_with_zero_new_diamonds_leave_the_total_at_010(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host))->calculateTarget();
        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.10', 4
        ), 'precondition');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        // THREE ordinary admin edits in a row, zero new diamonds, all
        // through the real /admin/targets route (add-a-tier branch) -
        // exactly the "نوبة واحدة مركّزة" cadence the owner described.
        foreach ([[2500, 30], [5000, 50], [7500, 70]] as [$diamonds, $usd]) {
            $this->addLevelOnTheTargetPage($admin, (int) $diamonds, self::oldPercentInDollars($diamonds, $usd), self::oldPercentInDollars($diamonds, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

            $total = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
            $this->assertSame(0, bccomp((string) $total, '0.10', 4),
                "THE NUMBER after diamonds={$diamonds}: total must stay exactly \$0.10, never inflate");
        }

        $rawCounter = (float) DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)->value('monthly_diamond_received');
        $this->assertSame(0, bccomp((string) $rawCounter, '3000', 4),
            'THE RAW COUNTER: still exactly 3000 after three edits - never touched');

        $offsetTotal = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetTotal, '3000', 4),
            'the offset accumulates the remaining amount exactly once, not once per edit - 3000 total, not 9000');
    }

    public function test_a_downward_edit_prices_new_diamonds_at_the_lower_rate_for_real(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 30, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        (new HostEarningsService($this->host))->calculateTarget();
        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.30', 4
        ), 'precondition: 1000 diamonds -> $1, 30% -> $0.30');

        // DOWNWARD EDIT: the same 1000-diamond tier's host amount moves from 30% ($0.30) to 5% ($0.05), saved on the target page
        // (the agencies split, card 6: the old pending edit + Confirm is gone with TargetController).
        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->editLevelOnTheTargetPage($admin, 1000, [null, self::oldPercentInDollars(1000, 5)])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.30', 4
        ), 'the $0.30 already closed and permanent must not move');

        // NEW diamonds arrive AFTER the reset - exactly 1000, enough to
        // clear the (now cheaper) tier for real.
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 4000]);
        User::query()->whereKey($this->host->id)->update(['target_earning_needs_update' => 1]);

        Artisan::call('users:update-salaries');

        $openRow = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->first();
        $this->assertNotNull($openRow, 'a fresh row must open for the diamonds earned after the reset');
        $this->assertSame(0, bccomp((string) $openRow->earning_usd, '0.05', 4),
            'THE NUMBER: 1000 diamonds -> $1, 5% -> $0.05 - the LOWER rate applies for real, no floor holding it at the old $0.30 level');

        $total = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
        $this->assertSame(0, bccomp((string) $total, '0.35', 4),
            '$0.30 already banked plus $0.05 freshly earned - not a floor-protected re-statement of the old figure');
    }

    public function test_a_mid_tier_host_loses_progress_when_the_ladder_changes(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        // THE OWNER'S OWN EXAMPLE: 800 diamonds, below the first (only)
        // tier's 1000-diamond requirement - real progress, zero salary yet.
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 800]);

        (new HostEarningsService($this->host))->calculateTarget();
        $preRow = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(0, bccomp((string) $preRow->earning_usd, '0.00', 4), 'precondition: below the only tier, $0');
        $this->assertSame('800', (string) $preRow->achieved_diamond, 'precondition: 800 diamonds of real progress recorded');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 5000, self::oldPercentInDollars(5000, 50), self::oldPercentInDollars(5000, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        // THE RULE, ACCEPTED AS-IS: the raw counter still shows 800 (the
        // host really did receive 800 diamonds - never erased), but the
        // TARGET COMPUTATION sees zero from here on - the 800 diamonds of
        // progress toward the very next tier are gone, by the rule itself.
        $rawCounter = (float) DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)->value('monthly_diamond_received');
        $this->assertSame(0, bccomp((string) $rawCounter, '800', 4),
            'the raw counter must still show the real 800 diamonds this host actually received');

        $offset = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offset, '800', 4),
            'THE RULE: the full 800 is offset, even though it never crossed any tier - the owner\'s own accepted consequence');

        Artisan::call('users:update-salaries');

        $stillZero = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
        $this->assertSame(0, bccomp((string) $stillZero, '0.00', 4), 'total stays $0 - nothing was ever owed, nothing changes');
    }

    /**
     * CRITICAL, fifth adversarial review, fourth pass, 2026-09-24 - the
     * exact repro on fifteen_days (two clients' own period type): three
     * ordinary edits, zero new diamonds, must stay $0.10 three times, not
     * $0.10 -> $0.85 -> $1.60 -> $2.35 (the literal shape a sixth review
     * already proved was never a settlement, reproduced here through a
     * sub-monthly period because closeOpenTieredWindowsForLadderChange()
     * closes every period type but the counter reset used to apply to
     * monthly only).
     */
    public function test_three_consecutive_edits_on_fifteen_days_with_zero_new_diamonds_leave_the_total_at_010(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 5, 12, 0, 0, 'UTC'));
        $this->seedCommonSettings();
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY, 'value' => 'fifteen_days']);
        Common::forgetSettingCaches(\Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY);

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

        // Sub-monthly reads the per-gift ledger directly, not
        // monthly_diamond_receives.
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1,
            'giftPrice' => 3000, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $this->host->id, 'agency_id' => $agencyId,
            'is_play' => 2, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);

        (new HostEarningsService($this->host))->calculateTarget();
        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.10', 4
        ), 'precondition');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        foreach ([[2500, 30], [5000, 50], [7500, 70]] as [$diamonds, $usd]) {
            $this->addLevelOnTheTargetPage($admin, (int) $diamonds, self::oldPercentInDollars($diamonds, $usd), self::oldPercentInDollars($diamonds, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

            $total = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
            $this->assertSame(0, bccomp((string) $total, '0.10', 4),
                "THE NUMBER after diamonds={$diamonds} (fifteen_days): total must stay exactly \$0.10, never inflate");
        }

        $rawLedgerTotal = (float) DB::table('gift_logs')->where('receiver_id', $this->host->id)->sum('giftPrice');
        $this->assertSame(0, bccomp((string) $rawLedgerTotal, '3000', 4),
            'the gift ledger itself is never touched - it is the single source of truth for every other feature');
    }

    /**
     * HIGH-2, fifth adversarial review, fourth pass, 2026-09-24. Measured:
     * raw 3000, an existing unit offset of 2000 (visible/already-correctly-
     * priced total: 1000, paid $0.10) - the write side used to compute the
     * new ladder offset from the raw counter alone, writing 3000 instead of
     * 1000. The next 1000 REAL diamonds then read
     * 4000 - 2000 (unit) - 3000 (wrong ladder offset) = -1000, floored to
     * zero - a full tier's worth of real diamonds lost.
     */
    public function test_the_ladder_offset_write_subtracts_the_existing_unit_offset_too(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        // 2000 of those 3000 were already paid out as units earlier this
        // month (a tiered <-> unit round trip), leaving 1000 visible.
        \Modules\Targets\Entities\UnitTargetDiamondOffset::add(
            $this->host->id, $agencyId, Carbon::now()->format('Y-m-d'), 2000
        );

        (new HostEarningsService($this->host))->calculateTarget();
        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.10', 4
        ), 'precondition: 1000 visible diamonds clear the 1000-diamond tier -> $0.10');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $ladderOffset = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $ladderOffset, '1000', 4),
            'THE NUMBER: the ladder offset must be 1000 (3000 raw - 2000 already-unit-offset), never the full 3000');

        // 1000 REAL new diamonds arrive.
        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 4000]);
        User::query()->whereKey($this->host->id)->update(['target_earning_needs_update' => 1]);

        Artisan::call('users:update-salaries');

        $openRow = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->first();
        $this->assertNotNull($openRow, 'THE FIX: the real 1000 new diamonds must not be lost - a fresh row must open for them');
        $this->assertSame(0, bccomp((string) $openRow->earning_usd, '0.10', 4),
            'THE NUMBER: 4000 - 2000 (unit) - 1000 (ladder, correct) = 1000 visible -> matches the 1000-diamond tier -> $0.10, not $0.00');
    }

    /**
     * Requested explicitly, fifth adversarial review, fifth pass, 2026-09-24
     * - "manual review is not a substitute for a red-before-green test."
     *
     * WHY THE GATE EXISTS, found while writing this test rather than assumed
     * safe by inspection: SettleTargetSystemSwitch::dispatch() (the job that
     * settles and closes whatever tiered rows were open at a switch to unit)
     * is QUEUED afterCommit(), never synchronous
     * (UnitTargetSystemChangeObserver::created()) - a REAL, unbounded window
     * exists between the switch becoming live and that job actually running.
     * A ladder edit landing in that window must leave any such row
     * completely alone: not closed (that is SettleTargetSystemSwitch's own
     * final-recompute-then-close, which this bulk flag-flip does not do),
     * and therefore not offset either - both are proven here, not just "zero
     * offset written".
     */
    public function test_a_ladder_edit_while_the_unit_system_is_live_touches_nothing(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        // THE RACE, simulated directly: the unit system is live (set
        // directly, bypassing UnitTargetSystem::switchTo()'s own
        // observer/queue chain - QUEUE_CONNECTION=sync in testing would run
        // SettleTargetSystemSwitch synchronously and close this row for us,
        // masking the exact gap this test exists to prove), and a tiered
        // row is STILL OPEN from just before the flip - SettleTargetSystem
        // Switch has not run yet.
        (new HostEarningsService($this->host))->calculateTarget();
        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $rowId = $row->id;
        $this->assertSame(0, (int) $row->is_finished, 'precondition: the row is open, exactly as it would be mid-race');

        DB::table('settings')->updateOrInsert(
            ['key' => \Modules\Targets\Services\Earnings\UnitTargetSystem::SETTING_KEY],
            ['value' => \Modules\Targets\Services\Earnings\UnitTargetSystem::UNIT]
        );
        Common::forgetSettingCaches(\Modules\Targets\Services\Earnings\UnitTargetSystem::SETTING_KEY);
        $this->assertTrue(\Modules\Targets\Services\Earnings\UnitTargetSystem::isUnit(), 'precondition: the unit system reads as live');
        if (\Modules\Targets\Entities\UnitTargetPolicy::inForceAt() === null) {
            DB::table('unit_target_policies')->insert(['unit_diamonds' => 10000, 'unit_amount' => '1.0000', 'agency_amount' => '0.5000', 'bd_amount' => '0.0000', 'agency_percent' => '0', 'bd_percent' => '0',
                'effective_from' => Carbon::now()->subDay()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now()]);
        }

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $row->refresh();
        $this->assertSame($rowId, $row->id);
        $this->assertSame(0, (int) $row->is_finished,
            'THE FIX: a tiered row open during the unit-system race must not be closed here at all - that is SettleTargetSystemSwitch\'s job');
        $this->assertNull($row->closed_by);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '0.10', 4), 'untouched, including its value');

        $offsetCount = DB::table('target_ladder_diamond_offsets')->where('user_id', $this->host->id)->count();
        $this->assertSame(0, $offsetCount, 'THE ASKED-FOR NUMBER: zero ladder offset rows written while the unit system is live');

        // The ladder write itself still proceeds, ready for whenever the
        // system switches back to tiered.
        $this->assertSame(2, TargetGeneration::query()->count());
    }

    /**
     * CRITICAL-1, fifth adversarial review, sixth pass, 2026-09-24. Measured:
     * AgencyHostInviteService's accept-invite path (UserRepository::
     * updateAgencyId()) writes agency_id and never touches type_user at all
     * - a real, currently-earning host is left at the column default (0).
     * closeOpenTieredWindowsForLadderChange() has no type_user filter at
     * all, so it still closed this host's row; the offset write's old
     * `type_user != 0` filter silently excluded him from ever getting one -
     * reproducing the exact CRITICAL non-settlement shape ($0.10 -> $0.85 ->
     * $1.60 -> $2.35) for this specific, ordinary product state, on monthly,
     * in production today.
     */
    public function test_a_type_user_zero_host_still_gets_the_counter_reset(): void
    {
        $this->assertTheCounterResetReachesAHostLabelled(0);
    }

    /**
     * Adam 11-14 (M21): a member labelled 3 (a charge agency's owner, or a stale label) is a host: the tiered pass prices him since
     * agencies 1.7.66, so the ladder edit's offset must reach him too (resetMonthly's `type_user != 3` would let his total inflate).
     */
    public function test_a_member_labelled_3_still_gets_the_counter_reset(): void
    {
        $this->assertTheCounterResetReachesAHostLabelled(3);
    }

    private function assertTheCounterResetReachesAHostLabelled(int $label): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        $this->seedCommonSettings();

        $agencyId = $this->insertAgency(['status' => 1]);
        // type_user LEFT AT THE COLUMN DEFAULT (0) - exactly what
        // UserRepository::updateAgencyId() leaves a host at after accepting
        // an agency invite, never 1.
        $this->host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => $label]);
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
        $this->assertSame(0, bccomp(
            (string) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd'), '0.10', 4
        ), 'precondition');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        foreach ([[2500, 30], [5000, 50], [7500, 70]] as [$diamonds, $usd]) {
            $this->addLevelOnTheTargetPage($admin, (int) $diamonds, self::oldPercentInDollars($diamonds, $usd), self::oldPercentInDollars($diamonds, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

            $total = (float) UserTargetEarning::query()->where('user_id', $this->host->id)->sum('earning_usd');
            $this->assertSame(0, bccomp((string) $total, '0.10', 4),
                "THE NUMBER after diamonds={$diamonds} (type_user={$label}): total must stay exactly \$0.10, never inflate");
        }

        $offsetTotal = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetTotal, '3000', 4),
            'THE FIX: a type_user = 0 host must get the exact same offset as any other currently-earning host');
    }

    /**
     * CRITICAL-1, tenth adversarial review, 2026-09-24. Measured: a host
     * whose row already closed_by = agency_change EARLIER in this same
     * window (kickUserFromAgency() / ChangeAgencyAction, etc.) has NO open
     * row left, so closeOpenTieredWindowsForLadderChange()'s old
     * is_finished = 0 - only query never saw him at all - zero offset
     * written. HostEarningsService::reopenableClosedRow() still treats
     * closed_by = agency_change as reopenable, so the moment this host earns
     * again, that same row reopens under the NEW ladder with its diamonds
     * never priced against it - the identical "$0.10 -> $0.85"
     * non-settlement shape, just reached through the agency-change door
     * instead of the ladder-edit door.
     */
    public function test_a_host_already_closed_by_agency_change_in_this_window_still_gets_the_counter_reset(): void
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

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);

        // Simulates the state left behind by an agency-change close (e.g.
        // kickUserFromAgency()) that already happened earlier THIS window:
        // no open row left for this host at all, only a closed one, fully
        // paid ($0.10 for the 1000-diamond tier, same as every other test's
        // precondition here).
        DB::table('user_target_earnings')->insert([
            'user_id' => $this->host->id, 'user_agency_id' => $agencyId,
            'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
            'period_type' => 'monthly', 'period_start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
            'period_end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            'earning_usd' => '0.1000', 'agency_earning_usd' => '0.0200', 'bd_commission_usd' => '0.0100', 'app_profit' => '0.0000',
            'cut_amount' => '0.0000', 'achieved_diamond' => 3000, 'achieved_days' => 0, 'achieved_hours' => 0,
            'hours' => '0/0', 'days' => '0/0', 'diamond' => '1000/1000', 'remaining_diamond' => 0,
            'target_diamonds' => 1000, 'target_id' => Target::currentLadder()->first()->id ?? null,
            'is_finished' => 1, 'closed_by' => UserTargetEarning::CLOSED_BY_AGENCY_CHANGE,
            'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);

        $this->assertSame(0, UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 0)->count(),
            'precondition: no open row left for this host - only the closed agency_change one');

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->addLevelOnTheTargetPage($admin, (int) 5000, self::oldPercentInDollars(5000, 50), self::oldPercentInDollars(5000, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $closedRow = UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 1)->sole();
        $this->assertSame(UserTargetEarning::CLOSED_BY_AGENCY_CHANGE, $closedRow->closed_by,
            'the pre-existing agency_change row must keep its own closed_by, never overwritten to ladder_changed');
        $this->assertSame(0, bccomp((string) $closedRow->earning_usd, '0.10', 4), 'and its paid amount must not move');

        $offsetTotal = (float) DB::table('target_ladder_diamond_offsets')
            ->where('user_id', $this->host->id)->sum('diamonds');
        $this->assertSame(0, bccomp((string) $offsetTotal, '3000', 4),
            'THE FIX: a host already closed_by = agency_change in this same window must still get the counter reset, exactly like an is_finished = 0 host would');
    }
}
