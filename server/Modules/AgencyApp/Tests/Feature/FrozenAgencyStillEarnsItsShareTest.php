<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;

/**
 * Freezing an agency stops its withdrawals, not its entitlement (owner,
 * 2026-11-11). UserEarningsObserver used to skip the agency's monthly
 * aggregate and the BD's line when status != 1: the host's row carried the
 * agency's dollars and the agency's month showed nothing.
 */
class FrozenAgencyStillEarnsItsShareTest extends AgencyRegressionTestCase
{
    use PurgesTargetsTable;

    private int $agencyId = 0;

    private ?int $hostId = null;

    /** @var array<int, array> the BD lines the observer asked for */
    private array $bdLines = [];

    /** @var array<string,array>|null the feature-call registry as the process had it (null: setUp skipped before taking it) */
    private ?array $savedCalls = null;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'user_target_earnings', 'agency_target_earnings', 'monthly_diamond_receives', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        $this->purgeTargetsTable();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', TargetDiamondsRateService::KEY => '1000', 'zones_coins' => '1000'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        // The BD ports, captured: whichever feature answers them in production (the Bd feature owns both on a base that has it, and a second owner
        // is a LogicException), this test only needs the add-on to count as installed (so the BD amount is owed) and to see the ask. The registry is
        // put back in tearDown, so the capture never leaks into another test of the process.
        $registry = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->savedCalls = $registry->getValue();
        $calls = $this->savedCalls;
        $calls['bd.installed'] = ['owner' => 'agencies', 'fn' => fn (): bool => true];
        $calls['bd.record_host_earning'] = ['owner' => 'agencies', 'fn' => function (array $row): void {
            $this->bdLines[] = $row;
        }];
        $registry->setValue(null, $calls);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        if ($this->savedCalls !== null) {
            (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        }

        if ($this->hostId) {
            foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies', 'wallet_logs', 'users_wallets'] as $table) {
                DB::table($table)->where('user_id', $this->hostId)->delete();
            }
            DB::table('users')->where('id', $this->hostId)->delete();
        }
        if ($this->agencyId) {
            foreach (['agency_wallet_logs', 'agency_wallets', 'agency_target_earnings'] as $table) {
                DB::table($table)->where('agency_id', $this->agencyId)->delete();
            }
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }
        $this->purgeTargetsTable();

        parent::tearDown();
    }

    public function test_a_frozen_agency_gets_its_monthly_aggregate_and_its_bd_line_when_a_host_reaches_a_tier(): void
    {
        $this->agencyId = $this->insertAgency(['status' => 0, 'bd_id' => 4242]);
        $host = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1]);
        $this->hostId = (int) $host->id;
        UsersJoinedAgency::create(['agency_id' => $this->agencyId, 'user_id' => $host->id, 'type' => UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => Carbon::now()->subMonths(2)]);

        TargetGeneration::startNew([[
            'diamonds' => 100000, 'usd' => 70, 'hours' => 0, 'days' => 0,
            'agency_share' => 10, 'app_profit_percentage' => 20, 'db_percentage' => 5,
        ]], Carbon::create(2026, 1, 1));
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $this->agencyId, 'month' => 9, 'year' => 2026], ['monthly_diamond_received' => 100000]);

        (new HostEarningsService($host, month: 9, year: 2026))->calculateTarget(9, 2026);

        $row = UserTargetEarning::query()->where('user_id', $host->id)->sole();
        $this->assertGreaterThan(0, (float) $row->agency_earning_usd, 'precondition: the host\'s row carries the agency\'s share');
        $this->assertGreaterThan(0, (float) $row->bd_commission_usd, 'precondition: and the BD\'s');

        $aggregate = DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->where('month', 9)->where('year', 2026)->first();
        $this->assertNotNull($aggregate, 'the frozen agency\'s month exists in agency_target_earnings');
        $this->assertSame(0, bccomp((string) $aggregate->earning_usd, (string) $row->agency_earning_usd, 4), 'and holds exactly the share on the host\'s row');

        $this->assertNotEmpty($this->bdLines, 'the BD\'s line was asked for although the agency is frozen');
        $this->assertSame(4242, (int) $this->bdLines[0]['bd_id']);
        $this->assertSame(0, bccomp((string) $this->bdLines[0]['amount'], (string) $row->bd_commission_usd, 4));

        $this->assertSame(0, bccomp((string) DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('balance'), (string) $row->agency_earning_usd, 2), 'the share reached the entity wallet, where freezing only blocks withdrawal');
    }
}
