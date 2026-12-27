<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\Bd\Entities\Bd;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AdminPositions\Services\PositionHierarchyService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AdminPositions\Country\Entities\CountryAccount;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AdminPositions\Region\Entities\RegionAccount;

/**
 * Full hierarchy End-to-End scenario (team 1 — strict happy path), owner
 * request 2026-08-19, after the position/entity refactor shipped today.
 *
 * Proves the whole chain works together WITH THE NUMBERS, through the real
 * production models / services / observers / jobs (queue is sync in the regression
 * profile, so the wallet job runs inline). Nothing is asserted "close" — a
 * mismatched number is a failure.
 *
 * Chain:
 *   Region + manager  ->  Country + manager (parent derived by
 *   PositionHierarchyService)  ->  BD super admin (parent derived from
 *   country_id, refactor guard)  ->  Host agency under the BD  ->  Host joins
 *   ->  host works the mic + receives gifts to the target  ->  the live salary
 *   engine (HostEarningsService, the users:update-salaries cron path) runs  ->
 *   money lands in the host / agency owner wallets (users_wallets) and in the
 *   BD's bd_monthly_earnings ledger (Owner 2026-08-29: a BD has no app wallet leg —
 *   see step 8d/8f below)  ->  the merged Host-Earnings report + the app API
 *   both show the same numbers.
 *
 * Money model (verified against the live meow DB, read-only):
 *   settings zones_coins = 10000, diamonds = 100 (=> base achieved % = 1.0),
 *   settings hours/days/moments/reels absent (=> +0 bonus). Target level 3:
 *   diamonds=350000, usd=50, agency_share=10, db_percentage=5, moment/reel
 *   "0,0,0". app_profit_percentage is not an input: Target::saving derives it
 *   as the remainder 100 - usd - agency_share - db_percentage = 35 (owner
 *   decision 2026-09-07, see TargetController and BackfillTargetAppShare).
 *   getTargetUsd(d,pct) = floor((d/10000)*pct/100 * 100)/100.
 *     host earning_usd  = getTargetUsd(350000, 50) * 1.0 = 17.50
 *     agency_earning_usd= getTargetUsd(350000, 10) * 1.0 =  3.50
 *     dB (BD)       = getTargetUsd(350000,  5) * 1.0 =  1.75
 *     app_profit    = 0 (owner 11-11: a tier pays the host, the agency and the BD absolute amounts, no app share; it was 12.25 as the remainder before)
 *
 * Engine period: we drive HostEarningsService — the SAME entry point the
 * users:update-salaries cron uses (UserEarningsTrait::calculateUserSalary) —
 * for month 6 of the current year, so live_times / monthly_diamond_receives
 * must fall inside June, and the app API is queried for that same month (a
 * non-current month, so the API reads the stored ledger instead of
 * recomputing).
 */
class FullHierarchyE2EScenarioTest extends RegressionTestCase
{
    private const TARGET_DIAMONDS = 350000;
    private const EXPECT_HOST_SALARY  = 17.50;
    private const EXPECT_AGENCY_SALARY = 3.50;
    private const EXPECT_BD_DB          = 1.75;
    private const EXPECT_APP_PROFIT     = 0.0;   // no app share on a tier since the owner's 11-11 pricing model (host, agency, BD amounts only): the row records none

    private int $month = 6;
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'admin_users', 'countries', 'regions', 'region_countries', 'targets',
            'live_times', 'gift_logs', 'user_target_earnings', 'user_target',
            'users_joined_agencies', 'users_wallets', 'wallet_logs',
            'bd_monthly_earnings', 'bd_agency_host_earnings', 'agency_target_earnings',
            'milestones', 'settings',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        $this->year = (int) now()->year;

        // The money formulas read these settings via Cache::rememberForever with
        // no time TTL. meow_qa_test has no settings rows, so seed them to the
        // exact live values (inside the rolled-back transaction) and clear the
        // cache keys so this run reads OURS, not a value cached by a sibling test.
        $this->seedSetting('zones_coins', '10000');
        // the rate a tier is priced at is the agency target rate key first and zones_coins only while that is unset (the seeded server has it set): both are the live 10,000
        $this->seedSetting(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, '10000');
        $this->seedSetting('diamonds', '100');
        foreach (['hours', 'days', 'moments', 'reels', 'timezone', 'host_agency', 'hours_days'] as $k) {
            Cache::forget($k);
        }
        // Agency-salary aggregation (UserEarningsObserver) only fires when the
        // host_agency feature flag is on — mirror production.
        Cache::put('host_agency', 1);
    }

    protected function tearDown(): void
    {
        foreach (['zones_coins', 'diamonds', 'hours', 'days', 'moments', 'reels', 'timezone', 'host_agency', 'hours_days'] as $k) {
            Cache::forget($k);
        }
        parent::tearDown();
    }

    private function seedSetting(string $key, string $value): void
    {
        DB::table('settings')->where('key', $key)->delete();
        DB::table('settings')->insert([
            'key' => $key, 'value' => $value,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget($key);
    }

    // ───────────────────────── fixtures ─────────────────────────

    private function makeCountryRow(): int
    {
        // iso / iso3 carry a UNIQUE index; derive short unique values so repeated
        // runs (and sibling rows) never collide.
        $suffix = strtoupper(uniqid());
        $row = ['name' => 'QA-E2E-' . uniqid(), 'e_name' => 'QA-E2E-Country-' . uniqid()];
        foreach ([
            'phone_code' => '000', 'language' => 'en', 'iso' => 'Q' . $suffix, 'iso3' => 'QA' . $suffix,
            'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA',
            'status' => '0', 'coins' => 0,
        ] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return DB::table('countries')->insertGetId($row);
    }

    private function makeAdminRow(string $type, array $overrides = []): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'qa-e2e-' . $type . '-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-E2E-' . $type,
            'type'       => $type,
            'default'    => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function seedDefaults(): array
    {
        DB::table('admin_users')
            ->whereIn('type', ['region', 'country'])
            ->where('default', 1)
            ->update(['default' => 0]);

        return [
            'region'  => $this->makeAdminRow('region',  ['default' => 1, 'country_id' => 0]),
            'country' => $this->makeAdminRow('country', ['default' => 1, 'country_id' => 0]),
        ];
    }

    private function service(): PositionHierarchyService
    {
        return app(PositionHierarchyService::class);
    }

    /** Seed the six live target rows into the empty meow_qa_test targets table. */
    private function seedTargets(): void
    {
        $rows = [
            [1, 100000, 40.00], [2, 200000, 45.00], [3, 350000, 50.00],
            [4, 500000, 55.00], [5, 750000, 60.00], [6, 1000000, 65.00],
        ];
        $tiers = [];
        foreach ($rows as [$level, $diamonds, $usd]) {
            // `targets` is insert-only by generation (2026_09_23_030000); a bare
            // insert is refused. startNew numbers the levels and derives the
            // app share, so neither is passed.
            $tiers[] = [
                'diamonds' => $diamonds, 'usd' => $usd,
                'hours' => 100, 'days' => 26, 'minuts' => 0,
                'agency_share' => 10, 'db_percentage' => 5.00,
                'moment' => '0,0,0', 'reel' => '0,0,0',
            ];
        }
        TargetGeneration::startNew($tiers, now()->subMinute());
    }

    /**
     * The single scenario, run start-to-finish. One method so the chain state
     * carries forward exactly as production would build it.
     */
    public function test_full_hierarchy_money_and_reporting_e2e(): void
    {
        $report = [];
        $ok = fn (bool $c) => $c ? 'PASS' : 'FAIL';

        $defaults = $this->seedDefaults();
        $this->seedTargets();

        // ── Step 1: Region + assigned manager ──────────────────────────────
        $regionManagerAppUser = $this->makeUser();
        $regionManagerId = $this->makeAdminRow('region', ['app_id' => $regionManagerAppUser->id]);
        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-E2E-Region-' . uniqid(),
            'manager_id' => $regionManagerId,
            'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $regionRow = DB::table('regions')->where('id', $regionId)->first();
        $s1 = $regionRow && (int) $regionRow->manager_id === $regionManagerId && (int) $regionRow->coins === 0;
        $report[] = ['1 Region+manager', 'manager_id=' . $regionManagerId . ' coins=0', 'manager_id=' . ($regionRow->manager_id ?? 'null') . ' coins=' . ($regionRow->coins ?? 'null'), $ok($s1)];
        $this->assertTrue($s1, 'Region row + manager link + coins=0 must hold.');

        // ── Step 2: Country under region + manager ────────────────────────
        $countryId = $this->makeCountryRow();
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Country position minted / derived by the live service.
        $countryPosition = $this->service()->countryPositionFor($countryId);
        $derivedRegionMgr = $this->service()->regionManagerIdFor($countryId);
        $countryCoins = (int) DB::table('countries')->where('id', $countryId)->value('coins');
        $rcLinked = DB::table('region_countries')->where('region_id', $regionId)->where('country_id', $countryId)->exists();
        $s2 = $rcLinked
            && $derivedRegionMgr === $regionManagerId
            && (int) $countryPosition->parent_id === $regionManagerId
            && $countryCoins === 0;
        $report[] = ['2 Country+manager', 'region_countries linked; country.parent_id=' . $regionManagerId . ' (regions.manager_id); countries.coins=0', 'linked=' . ($rcLinked ? 1 : 0) . ' derivedMgr=' . $derivedRegionMgr . ' parent_id=' . $countryPosition->parent_id . ' coins=' . $countryCoins, $ok($s2)];
        $this->assertTrue($rcLinked, 'region_countries must link country to region.');
        $this->assertSame($regionManagerId, $derivedRegionMgr, 'CountryAccount.parent_id must derive from regions.manager_id via PositionHierarchyService.');
        $this->assertSame($regionManagerId, (int) $countryPosition->parent_id, 'Minted country position must hang under the region manager.');
        $this->assertSame(0, $countryCoins, 'countries.coins must be 0.');

        // ── Step 3: BD super admin under the country (refactor guard) ───────
        // parent_id must derive from country_id (the country position), NOT the
        // global default country account.
        $bdAppUser = $this->makeUser();
        $bd = new Bd();
        $bd->email   = 'qa-e2e-bd-' . uniqid();
        $bd->password   = bcrypt('secret-qa');
        $bd->name       = 'QA-E2E-BD';
        $bd->app_id     = $bdAppUser->id;
        $bd->country_id = $countryId;
        $bd->parent_id  = $this->service()->countryPositionFor($countryId)->id; // production BdController derivation
        $bd->save();
        $bdRow = DB::table('admin_users')->where('id', $bd->id)->first();
        $s3 = (int) $bdRow->parent_id === (int) $countryPosition->id
            && (int) $bdRow->parent_id !== (int) $defaults['country'];
        $report[] = ['3 BD parent derive', 'parent_id=' . $countryPosition->id . ' (country pos) NOT global default ' . $defaults['country'], 'parent_id=' . $bdRow->parent_id, $ok($s3)];
        $this->assertSame((int) $countryPosition->id, (int) $bdRow->parent_id, 'BD.parent_id must derive from country_id — the country own position.');
        $this->assertNotSame((int) $defaults['country'], (int) $bdRow->parent_id, 'BD must NOT fall back to the global default country account.');

        // ── Step 4: Host agency under the BD ───────────────────────────────
        $ownerAppUser = $this->makeUser(); // agency owner (wallet target for agency commission)
        $agency = new Agency();
        $agency->name         = 'QA-E2E-AG-' . uniqid();
        $agency->type         = 1;
        $agency->status       = 1;
        $agency->coins        = 0;
        $agency->is_frozen    = 0;
        $agency->bd_id        = $bd->id;
        $agency->country_id   = $countryId;
        $agency->app_owner_id = $ownerAppUser->id;
        $agency->save();
        $agencyRow = DB::table('agencies')->where('id', $agency->id)->first();
        $s4 = (int) $agencyRow->bd_id === (int) $bd->id && (int) $agencyRow->coins === 0;
        $report[] = ['4 Agency under BD', 'bd_id=' . $bd->id . ' coins=0', 'bd_id=' . $agencyRow->bd_id . ' coins=' . $agencyRow->coins, $ok($s4)];
        $this->assertSame((int) $bd->id, (int) $agencyRow->bd_id, 'agencies.bd_id must point to the BD.');
        $this->assertSame(0, (int) $agencyRow->coins, 'agencies.coins must be 0.');

        // ── Step 5: Host joins the agency ──────────────────────────────────
        $host = $this->makeUser([
            'type_user' => \Modules\AgencyApp\Support\UserHostType::HOST,
            'agency_id' => $agency->id,
            'monthly_days' => 26,
        ]);
        $joinDate = \Carbon\Carbon::create($this->year, $this->month, 1, 0, 0, 0);
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $agency->id, 'user_id' => $host->id,
            'type' => 1, 'join_date' => $joinDate,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $host->refresh();
        $s5 = (int) $host->agency_id === (int) $agency->id && (int) $host->type_user === \Modules\AgencyApp\Support\UserHostType::HOST;
        $report[] = ['5 Host joins', 'agency_id=' . $agency->id . ' type_user=' . \Modules\AgencyApp\Support\UserHostType::HOST, 'agency_id=' . $host->agency_id . ' type_user=' . $host->type_user, $ok($s5)];
        $this->assertSame((int) $agency->id, (int) $host->agency_id, 'host.agency_id must be the agency.');
        $this->assertSame(\Modules\AgencyApp\Support\UserHostType::HOST, (int) $host->type_user, 'host.type_user must be host (1).');

        // ── Step 6: Host works the mic + receives gifts to the target ──────
        // live_times: 30 days in June, >= hours_days(2h) each so all count as days,
        // total hours >= target.hours(100). Use the fixed `uid` column (today's fix).
        for ($d = 1; $d <= 30; $d++) {
            $ts = \Carbon\Carbon::create($this->year, $this->month, $d, 12, 0, 0);
            DB::table('live_times')->insert([
                'uid' => $host->id,
                'user_id' => $host->id,
                'start_time' => $ts->timestamp,
                'end_time' => (string) $ts->copy()->addHours(4)->timestamp,
                'hours' => 4.00,
                'days' => 1,
                'created_at' => $ts, 'updated_at' => $ts,
            ]);
        }
        // gift_logs: giftPrice sums to exactly the target diamonds, in June,
        // tagged with the host's agency (production history written on send).
        $giftDate = \Carbon\Carbon::create($this->year, $this->month, 15, 12, 0, 0);
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'QA', 'roomowner_id' => $host->id, 'giftNum' => 1,
            'giftPrice' => self::TARGET_DIAMONDS,
            'sender_id' => $ownerAppUser->id, 'receiver_id' => $host->id,
            'agency_id' => $agency->id,
            'created_at' => $giftDate, 'updated_at' => $giftDate,
        ]);
        // monthly_diamond_receives: the live engine (HostEarningsService via
        // User::getMonthlyDiamondReceivedForAgency) reads THIS bucket, scoped to
        // the host's agency — in production the increment-diamond queue
        // (incrementMonthlyDiamond) fills it per-agency on every gift. Seed it
        // exactly as that path would have.
        DB::table('monthly_diamond_receives')->insert([
            'user_id' => $host->id,
            'agency_id' => $agency->id,
            'month' => $this->month, 'year' => $this->year,
            'monthly_diamond_received' => self::TARGET_DIAMONDS,
            'created_at' => $giftDate, 'updated_at' => $giftDate,
        ]);

        // Sanity: the engine's own aggregates before it runs.
        $liveAgg = DB::table('live_times')->where('uid', $host->id)
            ->whereBetween('created_at', [$this->periodStart(), $this->periodEnd()])
            ->selectRaw('sum(hours) as hnum, count(days) as dnum')->first();
        $giftSum = (int) DB::table('gift_logs')->where('receiver_id', $host->id)
            ->where('agency_id', $agency->id)
            ->whereBetween('created_at', [$this->periodStart(), $this->periodEnd()])
            ->sum('giftPrice');
        $s6 = (float) $liveAgg->hnum >= 100 && (int) $liveAgg->dnum === 30 && $giftSum === self::TARGET_DIAMONDS;
        $report[] = ['6 Mic+gifts seeded', 'hours>=100 days=30 diamonds=' . self::TARGET_DIAMONDS, 'hours=' . $liveAgg->hnum . ' days=' . $liveAgg->dnum . ' diamonds=' . $giftSum, $ok($s6)];
        $this->assertGreaterThanOrEqual(100, (float) $liveAgg->hnum, 'seeded live hours must reach the target hours.');
        $this->assertSame(self::TARGET_DIAMONDS, $giftSum, 'seeded gift diamonds must equal the target diamonds exactly.');

        // ── Step 7: Run the live salary engine ─────────────────────────────
        $host->refresh();
        (new HostEarningsService($host, month: $this->month, year: $this->year))
            ->calculateTarget($this->month, $this->year);

        $salary = UserTargetEarning::where('user_id', $host->id)
            ->where('user_agency_id', $agency->id)
            ->where('month', $this->month)->where('year', $this->year)
            ->first();
        $s7 = $salary && (float) $salary->earning_usd > 0;
        $report[] = ['7 Engine -> earning_usd', 'user_target_earnings.earning_usd > 0', 'earning_usd=' . ($salary->earning_usd ?? 'NO ROW'), $ok($s7)];
        $this->assertNotNull($salary, 'HostEarningsService must create a user_target_earnings row.');
        $this->assertGreaterThan(0, (float) $salary->earning_usd, 'earning_usd must be > 0 after achieving the target.');

        // ── Step 8: Money by the numbers ───────────────────────────────────
        // 8a — the salary-line breakdown the engine computed.
        $s8sal = $this->approx((float) $salary->earning_usd, self::EXPECT_HOST_SALARY)
            && $this->approx((float) $salary->agency_earning_usd, self::EXPECT_AGENCY_SALARY)
            && $this->approx((float) $salary->bd_commission_usd, self::EXPECT_BD_DB)
            && $this->approx((float) $salary->app_profit, self::EXPECT_APP_PROFIT);
        $report[] = ['8a Salary breakdown', sprintf('earning_usd=%.2f agency=%.2f dB=%.2f app=%.2f', self::EXPECT_HOST_SALARY, self::EXPECT_AGENCY_SALARY, self::EXPECT_BD_DB, self::EXPECT_APP_PROFIT), sprintf('earning_usd=%.4f agency=%.4f dB=%.4f app=%.4f', $salary->earning_usd, $salary->agency_earning_usd, $salary->bd_commission_usd, $salary->app_profit), $ok($s8sal)];
        $this->assertEqualsWithDelta(self::EXPECT_HOST_SALARY, (float) $salary->earning_usd, 0.0001, 'host earning_usd number');
        $this->assertEqualsWithDelta(self::EXPECT_AGENCY_SALARY, (float) $salary->agency_earning_usd, 0.0001, 'agency_earning_usd number');
        $this->assertEqualsWithDelta(self::EXPECT_BD_DB, (float) $salary->bd_commission_usd, 0.0001, 'BD dB number');
        $this->assertEqualsWithDelta(self::EXPECT_APP_PROFIT, (float) $salary->app_profit, 0.0001, 'app_profit number');

        // 8b — host wallet credited (via UpdateUserWalletBalances, sync queue).
        $hostWallet = (float) DB::table('users_wallets')->where('user_id', $host->id)->value('balance');
        $s8host = $this->approx($hostWallet, self::EXPECT_HOST_SALARY);
        $report[] = ['8b Host wallet', number_format(self::EXPECT_HOST_SALARY, 2), number_format($hostWallet, 2), $ok($s8host)];
        $this->assertEqualsWithDelta(self::EXPECT_HOST_SALARY, $hostWallet, 0.01, 'host wallet balance');
        // 8c — the agency commission lands in the AGENCY's own wallet, not the
        // owner's personal one. Owner 2026-08-31: "صاحب الوكالة عنده محفظتين —
        // ده مكان وده مكان تاني خالص، ما تربطهمش ببعض." The agency is an entity
        // whose money must survive replacing the owner account, so
        // WalletHelper::addAllBalancesByDiffs now credits AgencyWalletHelper
        // (agency_wallets) instead of the owner's users_wallets row.
        $agencyWallet = \Modules\AgencyApp\Entities\AgencyWallet::where('agency_id', $agency->id)->first();
        $agencyBalance = $agencyWallet ? (float) \Modules\AgencyApp\Services\AgencyWalletHelper::available($agencyWallet) : 0.0;
        $s8ag = $this->approx($agencyBalance, self::EXPECT_AGENCY_SALARY);
        $report[] = ['8c Agency wallet', number_format(self::EXPECT_AGENCY_SALARY, 2), number_format($agencyBalance, 2), $ok($s8ag)];
        $this->assertEqualsWithDelta(self::EXPECT_AGENCY_SALARY, $agencyBalance, 0.01, 'agency wallet balance');

        // ...and the owner's personal wallet must stay untouched by it.
        $ownerPersonal = (float) DB::table('users_wallets')->where('user_id', $ownerAppUser->id)->value('balance');
        $this->assertSame(0.0, $ownerPersonal, 'agency commission must not land in the owner personal wallet.');

        // 8d — BD earnings must NOT be mirrored into any app wallet. Owner
        // 2026-08-29 ("Give a BD one way to sell, and one place its money
        // lives", commit c2831dc) removed this exact credit: a BD's commission
        // used to be written TWICE — once to bd_monthly_earnings (correct) and again to
        // whichever app account app_id happened to point at (a real double-
        // credit bug, confirmed live on a customer install per that commit's
        // message). WalletHelper::addAllBalancesByDiffs computes $bd_diff but
        // deliberately never spends it into a wallet since that date; bd_monthly_earnings
        // + bd_agency_host_earnings (step 8f below) is the ONLY source of BD
        // money. This replaces the prior assertion that expected the old,
        // now-intentionally-removed double-credit — that expectation predated
        // the fix by ten days (test authored 2026-08-19, fix shipped 2026-08-29)
        // and was simply never updated.
        $bdAppWalletRow = DB::table('users_wallets')->where('user_id', $bdAppUser->id)->first();
        $s8bd = $bdAppWalletRow === null;
        $report[] = ['8d BD app wallet (must not exist)', 'no row', $bdAppWalletRow === null ? 'no row' : 'balance=' . number_format((float) $bdAppWalletRow->balance, 2), $ok($s8bd)];
        $this->assertNull($bdAppWalletRow, 'A BD app-linked account must receive no wallet row at all — bd_monthly_earnings is the single source of BD money (see step 8f).');

        // 8e — agency_target_earnings aggregate (UserEarningsObserver, gated by host_agency).
        $agencySallary = (float) DB::table('agency_target_earnings')
            ->where('agency_id', $agency->id)->where('month', $this->month)->where('year', $this->year)
            ->value('earning_usd');
        $s8ags = $this->approx($agencySallary, self::EXPECT_AGENCY_SALARY);
        $report[] = ['8e agency_target_earnings', number_format(self::EXPECT_AGENCY_SALARY, 2), number_format($agencySallary, 2), $ok($s8ags)];
        $this->assertEqualsWithDelta(self::EXPECT_AGENCY_SALARY, $agencySallary, 0.01, 'agency_target_earnings aggregate');

        // 8f — BD ledger: bd_agency_host_earnings line + bd_monthly_earnings roll-up.
        $bahs = (float) DB::table('bd_agency_host_earnings')
            ->where('bd_id', $bd->id)->where('user_id', $host->id)->where('agency_id', $agency->id)
            ->where('month', $this->month)->where('year', $this->year)
            ->orderByDesc('id')->value('amount');
        $bdSalary = (float) DB::table('bd_monthly_earnings')
            ->where('bd_id', $bd->id)->where('month', $this->month)->where('year', $this->year)
            ->value('earning_usd');
        $s8bahs = $this->approx($bahs, self::EXPECT_BD_DB) && $this->approx($bdSalary, self::EXPECT_BD_DB);
        $report[] = ['8f BD salary ledger', 'line=' . number_format(self::EXPECT_BD_DB, 2) . ' rollup=' . number_format(self::EXPECT_BD_DB, 2), 'line=' . number_format($bahs, 2) . ' rollup=' . number_format($bdSalary, 2), $ok($s8bahs)];
        $this->assertEqualsWithDelta(self::EXPECT_BD_DB, $bahs, 0.01, 'bd_agency_host_earnings line');
        $this->assertEqualsWithDelta(self::EXPECT_BD_DB, $bdSalary, 0.01, 'bd_monthly_earnings roll-up');

        // ── Step 9: Host-Earnings report (merged page) surfaces this host ───
        // Assert at the exact data layer the merged HostEarningsController grid
        // is built from: model UserTargetEarning, where('earning_usd','>',0), hosts only
        // (type_user=host), scoped to the month/year, joined to the agency. This
        // is the report row — host name, hours, days, diamonds, wallet earnings.
        // (The HTTP-200 render + achievers-only + agency-subtitle contract of the
        // page itself is covered by tests/Feature/Admin/HostEarningsPageTest.)
        $reportRow = UserTargetEarning::query()
            ->with(['user', 'agency'])
            ->where('earning_usd', '>', 0)
            ->whereHas('user', fn ($q) => $q->where('type_user', \Modules\AgencyApp\Support\UserHostType::HOST))
            ->where('user_agency_id', $agency->id)
            ->where('month', $this->month)->where('year', $this->year)
            ->orderByDesc('earning_usd')
            ->first();
        // The engine stores diamond = "<achieved> / <target diamonds>"; the
        // achieved sum comes off monthly_diamond_receives (BIGINT), so it
        // renders as a plain integer.
        $expectDiamondStr = self::TARGET_DIAMONDS . ' / ' . self::TARGET_DIAMONDS;
        $reportShows = $reportRow
            && (int) $reportRow->user->id === (int) $host->id
            && $reportRow->user->name === $host->name
            && ($reportRow->agency->name ?? null) === $agency->name
            && $this->approx((float) $reportRow->earning_usd, self::EXPECT_HOST_SALARY)
            && (int) $reportRow->achieved_diamond === self::TARGET_DIAMONDS
            && (int) $reportRow->achieved_days === 30            // the days he lived in June (no longer users.monthly_days)
            && (int) $reportRow->achieved_hours === 120          // 30 * 4h
            && $reportRow->diamond === $expectDiamondStr
            && str_ends_with((string) $reportRow->hours, '/ 100') // achieved / target hours
            && str_ends_with((string) $reportRow->days, '/ 26');  // achieved / target days
        $report[] = [
            '9 Host-Earnings report',
            sprintf('host=%s agency=%s achH=120 achD=30 diamond=%s wallet=%.2f',
                $host->name, $agency->name, $expectDiamondStr, self::EXPECT_HOST_SALARY),
            $reportRow
                ? sprintf('host=%s agency=%s h=%s d=%s diamond=%s wallet=%.2f',
                    $reportRow->user->name, $reportRow->agency->name ?? '-', $reportRow->hours, $reportRow->days, $reportRow->diamond, $reportRow->earning_usd)
                : 'NO ROW',
            $ok($reportShows),
        ];
        $this->assertNotNull($reportRow, 'Host-Earnings grid query must find the achiever row.');
        $this->assertSame((int) $host->id, (int) $reportRow->user->id, 'report row is the host');
        $this->assertSame($agency->name, $reportRow->agency->name ?? null, 'report row carries the agency name');
        $this->assertSame(self::TARGET_DIAMONDS, (int) $reportRow->achieved_diamond, 'report achieved diamonds');
        // the days he lived, all 30 of June: a tier's hours and days are conditions, not a multiplier (owner 11-11), so the row records the days as they were, not capped at the tier's 26
        $this->assertSame(30, (int) $reportRow->achieved_days, 'report achieved days');
        $this->assertSame(120, (int) $reportRow->achieved_hours, 'report achieved hours');
        $this->assertSame($expectDiamondStr, $reportRow->diamond, 'report diamonds string = achieved/target');
        $this->assertStringEndsWith('/ 100', (string) $reportRow->hours, 'report hours target denominator');
        $this->assertStringEndsWith('/ 26', (string) $reportRow->days, 'report days target denominator');
        $this->assertEqualsWithDelta(self::EXPECT_HOST_SALARY, (float) $reportRow->earning_usd, 0.0001, 'report wallet earnings number');

        // ── Step 10: App API returns the same numbers ──────────────────────
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($host);
        $apiDate = sprintf('%04d-%02d', $this->year, $this->month);
        $api = $this->getJson('api/user-statistics?date=' . $apiDate);
        $api->assertOk();
        $apiUsd = (int) $api->json('data.total_usd');
        // total_usd = floor(sum(earning_usd - cut_amount) up to this month) = floor(17.50) = 17
        $expectApiUsd = (int) floor(self::EXPECT_HOST_SALARY);
        $s10 = $apiUsd === $expectApiUsd;
        $report[] = ['10 App API total_usd', (string) $expectApiUsd, (string) $apiUsd, $ok($s10)];
        $this->assertSame($expectApiUsd, $apiUsd, 'app API total_usd must equal floor(host earning_usd), the same ledger the panel reads.');

        // ── Emit the scenario table to the test output ─────────────────────
        $this->printScenarioTable($report);
    }

    // ───────────────────────── helpers ─────────────────────────

    private function periodStart(): \Carbon\Carbon
    {
        return \Carbon\Carbon::create($this->year, $this->month, 1, 0, 0, 0)->startOfMonth();
    }

    private function periodEnd(): \Carbon\Carbon
    {
        return \Carbon\Carbon::create($this->year, $this->month, 1, 0, 0, 0)->endOfMonth()->setTime(23, 59, 59);
    }

    private function approx(float $a, float $b): bool
    {
        return abs($a - $b) < 0.0001;
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-e2e-actor-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-E2E-ACTOR',
            'type'       => 'employee',
            'default'    => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator-' . uniqid(), ['name' => 'Administrator ' . uniqid()]);
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');
    }

    private function printScenarioTable(array $rows): void
    {
        $line = str_repeat('-', 130);
        $out = "\n" . $line . "\n";
        $out .= sprintf("%-22s | %-44s | %-44s | %s\n", 'STEP', 'EXPECTED', 'ACTUAL', 'RESULT');
        $out .= $line . "\n";
        foreach ($rows as [$step, $expected, $actual, $result]) {
            $out .= sprintf("%-22s | %-44s | %-44s | %s\n", $step, $expected, $actual, $result);
        }
        $out .= $line . "\n";

        // File is the reliable channel: encore's grid render pollutes stdout, so
        // the table is written to storage where it can always be read back.
        @file_put_contents(storage_path('logs/e2e-scenario-table.txt'), $out);
        fwrite(STDERR, $out);
    }
}
