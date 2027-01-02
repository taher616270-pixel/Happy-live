<?php

namespace Modules\Targets\Tests\Concerns;

use App\Models\User;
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
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;

/**
 * The world the switch-carry tests share: one host agency, hosts with a
 * monthly diamond bucket and an open tiered window, a ladder, a unit policy.
 *
 * COMMITTED, NOT ROLLED BACK (the same reason SettleTargetSystemSwitchAnchorTest
 * gives): PurgesTargetsTable's DROP/CREATE TRIGGER implicitly COMMITs, so the
 * base class's transaction is gone by the time a test runs. Everything is
 * deleted again in cleanUpTheWorld().
 */
trait BuildsASwitchCarryWorld
{
    use PurgesTargetsTable;
    use PurgesUnitTargetPolicyTables;

    protected int $agencyId = 0;

    /** @var array<int, int> user ids this test created */
    protected array $hostIds = [];

    protected function buildTheWorld(): void
    {
        foreach (['targets', 'target_generations', 'unit_target_policies', 'unit_target_system_changes', 'user_target_earnings', 'monthly_diamond_receives', 'f_targets__switch_hosts', 'unit_target_counters'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        $this->purgeTargetsTable();

        // The DDL above implicitly COMMITTED the base class's transaction while
        // the connection still counts it as open: every DB::transaction() the
        // code under test opens from here would be a SAVEPOINT on nothing -
        // no atomicity at all, and a failed host would leave its half-written
        // rows behind. Bring the counter back to zero so the settlement's
        // transactions are real ones; the fixtures are committed and deleted
        // by cleanUpTheWorld() anyway.
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        Cache::forever('host_agency', 1);

        foreach ([
            'diamonds' => '100', 'hours' => '0', 'days' => '0',
            TargetDiamondsRateService::KEY => '1000', 'zones_coins' => '1000',
        ] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        // Rows other suites left committed would be settled by this test's switch.
        DB::table('user_target_earnings')->where('is_finished', 0)->update(['is_finished' => 1]);
        DB::table('f_targets__switch_hosts')->delete();

        $this->agencyId = $this->insertAgency(['status' => 1]);
    }

    protected function cleanUpTheWorld(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();

        foreach ($this->hostIds as $id) {
            DB::table('user_target_earnings')->where('user_id', $id)->delete();
            DB::table('monthly_diamond_receives')->where('user_id', $id)->delete();
            DB::table('users_joined_agencies')->where('user_id', $id)->delete();
            DB::table('unit_target_accruals')->where('user_id', $id)->delete();
            DB::table('unit_target_payouts')->where('user_id', $id)->delete();
            DB::table('unit_target_counters')->where('user_id', $id)->delete();
            DB::table('unit_target_diamond_offsets')->where('user_id', $id)->delete();
            DB::table('unit_target_returned_carries')->where('user_id', $id)->delete();
            DB::table('target_earning_unsettled_hosts')->where('user_id', $id)->delete();
            DB::table('wallet_logs')->where('user_id', $id)->delete();
            DB::table('users_wallets')->where('user_id', $id)->delete();
            DB::table('users')->where('id', $id)->delete();
        }

        if ($this->agencyId) {
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }

        DB::table('f_targets__switch_hosts')->delete();
        $this->purgeUnitTargetPolicyTables();
        $this->purgeTargetsTable();
    }

    protected function host(array $overrides = []): User
    {
        $host = $this->makeUser(array_merge(['agency_id' => $this->agencyId, 'type_user' => 1], $overrides));
        $this->hostIds[] = (int) $host->id;

        if ((int) $host->agency_id !== 0) {
            UsersJoinedAgency::create([
                'agency_id' => (int) $host->agency_id,
                'user_id' => $host->id,
                'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
                'join_date' => Carbon::now()->copy()->subMonths(2),
            ]);
        }

        return $host;
    }

    /** Tiers of $diamonds each paying $usdPercent of the tier's dollar value (rate 1000 diamonds = $1). */
    protected function ladder(int|array $diamonds, int $usdPercent = 70, ?Carbon $from = null): void
    {
        $rows = [];
        foreach ((array) $diamonds as $tier) {
            $rows[] = [
                'diamonds' => $tier, 'usd' => $usdPercent, 'hours' => 0, 'days' => 0,
                'agency_share' => 10, 'app_profit_percentage' => 20, 'db_percentage' => 5,
            ];
        }

        TargetGeneration::startNew($rows, $from ?? Carbon::create(2026, 1, 1));
    }

    /** The host's monthly bucket for the month the clock stands in, then a real tiered pass that opens the window's row. */
    protected function receivedThisMonth(User $host, int $diamonds): UserTargetEarning
    {
        $now = Carbon::now();

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $host->id, 'agency_id' => (int) $host->agency_id,
            'month' => (int) $now->month, 'year' => (int) $now->year,
        ], ['monthly_diamond_received' => $diamonds]);

        (new HostEarningsService($host, month: (int) $now->month, year: (int) $now->year))->calculateTarget((int) $now->month, (int) $now->year);

        return UserTargetEarning::query()->where('user_id', $host->id)
            ->where('month', (int) $now->month)->where('year', (int) $now->year)->where('is_finished', 0)->sole();
    }

    /** The owner's example price: $unitDiamonds diamonds = $1.00 to the host, 10% of it to the agency, 5% to the BD. */
    protected function policy(int $unitDiamonds = 10000, string $unitAmount = '1.0000'): UnitTargetPolicy
    {
        // one instant for both: two calls of now() can fall on two seconds, and a version that starts a second before it is judged is refused
        $at = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => $unitDiamonds, 'unit_amount' => $unitAmount,
            'agency_percent' => '10.00', 'bd_percent' => '5.00',
            'effective_from' => $at,
        ]);
        $policy->validatedAt = $at;
        $policy->save();

        return $policy;
    }

    /** Flip the system and return the change id (the settlement is NOT run: tests run it explicitly). */
    protected function switchTo(string $system): int
    {
        UnitTargetSystem::switchTo($system, null);

        return (int) DB::table('unit_target_system_changes')->max('id');
    }

    protected function hostBalance(User|int $host): string
    {
        $id = $host instanceof User ? (int) $host->id : $host;

        return bcadd((string) (DB::table('users_wallets')->where('user_id', $id)->value('balance') ?? '0'), '0', 4);
    }

    protected function agencyBalance(): string
    {
        return bcadd((string) (DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('balance') ?? '0'), '0', 4);
    }

    protected function counterOf(User|int $host): ?object
    {
        $id = $host instanceof User ? (int) $host->id : $host;

        return DB::table('unit_target_counters')->where('user_id', $id)->first();
    }

    protected function queueRow(int $changeId, User|int $host): ?object
    {
        $id = $host instanceof User ? (int) $host->id : $host;

        return DB::table('f_targets__switch_hosts')->where('change_id', $changeId)->where('user_id', $id)->first();
    }

    protected function ledger(): UnitTargetLedger
    {
        return app(UnitTargetLedger::class);
    }
}
