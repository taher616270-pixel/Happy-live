<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Earnings;

use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Console\RemainingDiamondUsersCommand;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;

/**
 * Owner 11-16, with his own numbers: levels at 100,000 and 200,000; the host made 150,000 in the month - he reached 100,000 and was paid for
 * it - and the month ended. The excess is 150,000 - 100,000 = 50,000 diamonds, and the admin's choice decides where they go:
 *   nothing   the app's profit: a burn of the agencies' pool:excess_diamonds in the coin ledger, at the user-diamond price;
 *   coins     the host's coins at the user-diamond price (wallet.diamond_quote), credited through the wallet;
 *   diamonds  carried into the next month as they are: a first level of 50,000 there is reached at once and paid.
 * Nothing is paid twice, and a second run of the sweep moves nothing. The wallet's own ports answer (wallet 1.24.0): the user-diamond price is
 * set to 80% (convert_pct_diamond 8000: 50,000
 * diamonds = 40,000 coins) until the wallet answers it; the credit is the wallet's own.
 */
final class ExcessDiamondsAtPeriodEndTest extends AgencyRegressionTestCase
{
    use PurgesTargetsTable;

    private const LADDER = [
        ['diamonds' => 50000, 'usd' => 30, 'host_usd' => 30, 'agency_usd' => 3, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ['diamonds' => 200000, 'usd' => 150, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
    ];

    private ?array $savedCalls = null;

    /** @var list<int> */
    private array $agencies = [];

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['targets', 'target_generations', 'user_target_earnings', 'monthly_diamond_receives', 'remaining_diamonds'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
        $this->purgeTargetsTable();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', TargetDiamondsRateService::KEY => '1000', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
        }
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        $this->savedCalls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->price(true);
        TargetGeneration::startNew(self::LADDER, Carbon::create(2026, 1, 1));
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    protected function tearDown(): void
    {
        if ($this->savedCalls !== null) {
            (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        }
        Carbon::setTestNow();
        foreach ($this->users as $id) {
            foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies', 'remaining_diamonds', 'user_coin_logs', 'gift_logs'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where($table === 'gift_logs' ? 'receiver_id' : 'user_id', $id)->delete();
                }
            }
            DB::table('users')->where('id', $id)->delete();
        }
        foreach ($this->agencies as $id) {
            foreach (['agency_wallet_logs', 'agency_wallets', 'agency_target_earnings'] as $table) {
                DB::table($table)->where('agency_id', $id)->delete();
            }
            DB::table('agencies')->where('id', $id)->delete();
        }
        DB::table('settings')->whereIn('key', ['remaining_diamonds_action', 'remaining_diamonds', 'convert_pct_diamond'])->delete();
        $this->purgeTargetsTable();
        Cache::flush();
        parent::tearDown();
    }

    /** the wallet's user-diamond price, as the admin sets it on the wallet's settings: 80% (10,000 diamonds = 8,000 coins), or none set */
    private function price(bool $set, string $bp = '8000'): void
    {
        DB::table('settings')->where('key', 'convert_pct_diamond')->delete();
        if ($set) {
            DB::table('settings')->insert(['key' => 'convert_pct_diamond', 'value' => $bp]);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    /** the agencies' profit legs of the coin ledger for a host (the wallet's own table) */
    private function profitLegs(int $hostId): \Illuminate\Support\Collection
    {
        return DB::table('f_wallet__coin_ledger')->where('feature', 'agencies')->where('account_ref', 'pool:excess_diamonds')
            ->where('idempotency_key', 'like', 'host-excess-diamonds:%:' . $hostId)->get();
    }

    private function mode(string $mode): void
    {
        foreach (['remaining_diamonds_action' => '1', 'remaining_diamonds' => $mode] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    /** the owner's host: 150,000 in September, the 100,000 level reached and paid */
    private function hostOf150k(int $made = 150000): array
    {
        $agency = $this->insertAgency(['status' => 1]);
        $this->agencies[] = $agency;
        $host = $this->makeUser(['agency_id' => $agency, 'type_user' => 1, 'coin_balance' => 0]);
        $this->users[] = (int) $host->id;
        UsersJoinedAgency::create(['agency_id' => $agency, 'user_id' => $host->id, 'type' => UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => Carbon::now()->subMonths(2)]);
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 9, 'year' => 2026], ['monthly_diamond_received' => $made]);
        (new HostEarningsService($host->fresh(), month: 9, year: 2026))->calculateTarget(9, 2026);

        $row = UserTargetEarning::query()->where('user_id', $host->id)->where('month', 9)->where('year', 2026)->firstOrFail();
        $this->assertEqualsWithDelta(70.0, (float) $row->earning_usd, 0.0001, 'the 100,000 level is paid');
        $this->assertSame($made - 100000, (int) $row->remaining_diamond, 'the excess is what was made - 100,000');

        return [$host, $agency];
    }

    /** the month is over: the sweep runs in October, on September's open rows */
    private function sweep(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 0, 10, 0, 'UTC'));
        Cache::flush();
        Cache::forever('host_agency', 1);
        Artisan::call('remaining-diamonds');
    }

    private function rows(User $host): \Illuminate\Support\Collection
    {
        return DB::table('remaining_diamonds')->where('user_id', $host->id)->get();
    }

    public function test_do_nothing_books_the_50000_as_the_apps_profit_at_the_user_diamond_price(): void
    {
        $this->mode('nothing');
        [$host, $agency] = $this->hostOf150k();
        $this->sweep();

        $leg = $this->profitLegs((int) $host->id)->sole();
        $this->assertSame([-40000, 'burn_final', 'agencies-excess-diamonds', 'burn', 'excess_diamonds'], [(int) $leg->amount, $leg->class, $leg->reason, $leg->counterparty_kind, $leg->counterparty_ref]);
        $this->assertSame("host-excess-diamonds:{$agency}:monthly-2026-09:{$host->id}", $leg->idempotency_key);
        $this->assertSame(40000, (int) DB::table('f_wallet__coin_ledger')->where('txn_id', $leg->txn_id)->where('leg_no', 2)->value('amount'), 'the burn side keeps the 40,000 for the app');
        $row = $this->rows($host)->sole();
        $this->assertSame(['app_profit', 40000, 50000, 8000], [$row->type, (int) $row->amount, (int) $row->remaining, (int) $row->convert_bp]);
        $this->assertGreaterThan(0, (int) $row->rate_n, 'the coin price of the day');
        $this->assertSame(0, (int) $host->fresh()->coin_balance, 'the host gets nothing');

        $this->sweep();
        $this->assertCount(1, $this->profitLegs((int) $host->id), 'a second run books nothing more');
        $this->assertCount(1, $this->rows($host));
    }

    public function test_the_switch_off_is_do_nothing(): void
    {
        DB::table('settings')->where('key', 'remaining_diamonds_action')->delete();
        DB::table('settings')->insert(['key' => 'remaining_diamonds_action', 'value' => '0']);
        $this->assertSame('nothing', RemainingDiamondUsersCommand::mode());
        [$host] = $this->hostOf150k();
        $this->sweep();

        $this->assertSame('app_profit', $this->rows($host)->sole()->type);
    }

    public function test_coins_credit_the_host_40000_coins_at_the_user_diamond_price_once(): void
    {
        $this->mode('coins');
        [$host] = $this->hostOf150k();
        $this->sweep();

        $this->assertSame(40000, (int) $host->fresh()->coin_balance, '50,000 diamonds at 80%');
        $row = $this->rows($host)->sole();
        $this->assertSame(['coins', 40000, 50000, 8000], [$row->type, (int) $row->amount, (int) $row->remaining, (int) $row->convert_bp]);
        $this->assertCount(0, $this->profitLegs((int) $host->id), 'no profit line: the host has them');

        $this->sweep();
        $this->assertSame(40000, (int) $host->fresh()->coin_balance, 'a second run pays nothing more');
        $this->assertCount(1, $this->rows($host));
    }

    public function test_coins_with_no_price_set_are_the_apps_profit_and_the_host_gets_none(): void
    {
        $this->mode('coins');
        $this->price(false);
        [$host] = $this->hostOf150k();
        $this->sweep();

        $this->assertSame(0, (int) $host->fresh()->coin_balance);
        $row = $this->rows($host)->sole();
        $this->assertSame(['app_profit', 0, 50000], [$row->type, (int) $row->amount, (int) $row->remaining], 'booked as the app\'s, with no coin value');
    }

    public function test_carry_moves_the_50000_into_october_where_a_first_level_of_50000_is_reached_and_paid_once(): void
    {
        $this->mode('diamonds');
        [$host, $agency] = $this->hostOf150k();
        $this->sweep();

        $this->assertSame(50000, (int) MonthlyDiamondReceive::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->value('monthly_diamond_received'), 'carried as they are');
        $this->assertSame('diamonds', $this->rows($host)->sole()->type);

        (new HostEarningsService($host->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);
        $october = UserTargetEarning::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->firstOrFail();
        $this->assertEqualsWithDelta(30.0, (float) $october->earning_usd, 0.0001, 'the 50,000 level of October, reached by the carry');

        $this->sweep();
        $this->assertSame(50000, (int) MonthlyDiamondReceive::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->value('monthly_diamond_received'), 'a second run carries nothing more');
        $this->assertEqualsWithDelta(70.0, (float) UserTargetEarning::query()->where('user_id', $host->id)->where('month', 9)->value('earning_usd'), 0.0001, 'September keeps what it paid');
    }

    /** Youssef 11-16: the coins cost only the diamonds the quote says; the rest is still the host's, carried into the new month */
    public function test_coins_charge_only_the_cost_and_carry_the_rest_of_an_uneven_excess(): void
    {
        $this->mode('coins');
        [$host] = $this->hostOf150k(150001); // 50,001 over: 40,000 coins cost 50,000, 1 diamond left
        $this->sweep();

        $this->assertSame(40000, (int) $host->fresh()->coin_balance);
        $coins = $this->rows($host)->firstWhere('type', 'coins');
        $this->assertSame([40000, 50000], [(int) $coins->amount, (int) $coins->remaining], 'the coins and the diamonds they cost');
        $this->assertSame(1, (int) $this->rows($host)->firstWhere('type', 'diamonds')->amount, 'the one diamond left is carried, not lost');
        $this->assertSame(1, (int) MonthlyDiamondReceive::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->value('monthly_diamond_received'));

        $this->sweep();
        $this->assertSame(40000, (int) $host->fresh()->coin_balance, 'a second run pays nothing more');
        $this->assertSame(1, (int) MonthlyDiamondReceive::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->value('monthly_diamond_received'), 'nor carries more');
    }

    // ------------------------------------------------------------------ Youssef's review of 1.7.76/1.7.78

    /** one host whose excess cannot be priced (an impossible amount) fails alone: the others of the month are still paid */
    public function test_a_failing_host_does_not_stop_the_rest_of_the_month(): void
    {
        $this->mode('coins');
        [$poison] = $this->hostOf150k();
        DB::table('user_target_earnings')->where('user_id', $poison->id)->update(['remaining_diamond' => 9_000_000_000_000_001]);
        [$good] = $this->hostOf150k();
        $this->sweep();

        $this->assertSame(40000, (int) $good->fresh()->coin_balance, 'the host after the failing one is paid');
        $this->assertSame(0, (int) $poison->fresh()->coin_balance);
        $this->assertCount(0, $this->rows($poison), 'the failing host rolled back whole: the next run takes him again');
    }

    /** a price is set but the excess buys no coin (Salim 11-16): the diamonds are still the host's - carried, never the app's */
    public function test_an_excess_too_small_for_a_coin_is_carried_not_taken(): void
    {
        $this->price(true, '1'); // 0.01%: 5 diamonds buy no coin
        $this->mode('coins');
        [$host] = $this->hostOf150k(100005);
        $this->sweep();

        $this->assertSame(0, (int) $host->fresh()->coin_balance);
        $this->assertSame(['diamonds'], $this->rows($host)->pluck('type')->all(), 'carried, no app_profit row');
        $this->assertSame(5, (int) MonthlyDiamondReceive::query()->where('user_id', $host->id)->where('month', 10)->where('year', 2026)->value('monthly_diamond_received'));
        $this->assertCount(0, $this->profitLegs((int) $host->id));
    }

    /** the guard rows lost (a restore, a purge): the wallet's key of this excess still stops a second payment */
    public function test_the_wallet_key_stops_a_second_payment_when_the_guard_rows_are_gone(): void
    {
        $this->mode('coins');
        [$host] = $this->hostOf150k();
        $this->sweep();
        $this->assertSame(40000, (int) $host->fresh()->coin_balance);

        DB::table('remaining_diamonds')->where('user_id', $host->id)->delete();
        $this->sweep();

        $this->assertSame(40000, (int) $host->fresh()->coin_balance, 'the same key credits nothing the second time');
    }

    /**
     * The guard read under the user's lock (deterministic): another process commits this host's conversion the moment the sweep takes the
     * lock. The guard read inside the transaction sees it and nothing is paid or booked; without the lock the moment never comes (the test
     * says so), without the inner guard the host is paid twice. Coins, then the profit.
     */
    public function test_the_guard_read_under_the_lock_stops_what_another_process_committed(): void
    {
        foreach (['coins', 'nothing'] as $mode) {
            $this->mode($mode);
            [$host] = $this->hostOf150k();
            $locked = false;
            DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$locked, $host): void {
                if ($locked || ! str_contains($sql, 'for update') || ! str_contains($sql, '`users`') || ! in_array((int) $host->id, array_map('intval', $bindings), true)) {
                    return;
                }
                $locked = true;
                // the other process's conversion, committed while this one waited for the lock
                DB::table('remaining_diamonds')->insert(['user_id' => $host->id, 'amount' => 1, 'type' => 'coins', 'remaining' => 1, 'month' => 9, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);
            });
            $this->sweep();

            $this->assertTrue($locked, "{$mode}: the sweep reads the host under his lock");
            $this->assertSame(0, (int) $host->fresh()->coin_balance, "{$mode}: nothing paid on top of the other process");
            $this->assertCount(0, $this->profitLegs((int) $host->id), "{$mode}: nothing booked on top of the other process");
            $this->assertCount(1, $this->rows($host), "{$mode}: the other process's row only");
        }
    }

    /** the switch off, or a stored value of no mode, is "do nothing" */
    public function test_the_switch_off_or_an_unknown_mode_is_do_nothing(): void
    {
        foreach (['0' => 'coins', '1' => 'everything'] as $switch => $value) {
            foreach (['remaining_diamonds_action' => $switch, 'remaining_diamonds' => $value] as $key => $v) {
                DB::table('settings')->where('key', $key)->delete();
                DB::table('settings')->insert(['key' => $key, 'value' => $v]);
            }
            Cache::flush();
            $this->assertSame('nothing', RemainingDiamondUsersCommand::mode(), "switch {$switch}, mode {$value}");
        }
        $this->mode('diamonds');
        $this->assertSame('diamonds', RemainingDiamondUsersCommand::mode());
    }

    public static function unevenExcesses(): array
    {
        return [['3333', 50001], ['3333', 7], ['7777', 23457], ['1', 99999], ['9999', 10001], ['10000', 12345], ['5000', 3], ['1', 5]];
    }

    /**
     * Youssef's sweep of uneven numbers: no coin is worth more than the diamonds paid for it, and every diamond of the excess is either paid
     * for or carried.
     *
     * @dataProvider unevenExcesses
     */
    public function test_no_coin_more_than_its_diamonds_and_no_diamond_lost(string $bp, int $excess): void
    {
        $this->price(true, $bp);
        $this->mode('coins');
        [$host] = $this->hostOf150k(100000 + $excess);
        $this->sweep();

        $rows = $this->rows($host);
        $coins = (int) $host->fresh()->coin_balance;
        $paid = $rows->firstWhere('type', 'coins');
        $carried = (int) ($rows->firstWhere('type', 'diamonds')->amount ?? 0);
        $cost = $paid ? (int) $paid->remaining : 0;

        $this->assertNull($rows->firstWhere('type', 'app_profit'), 'a price is set: nothing is the app\'s');
        $this->assertTrue($coins * 10000 <= $cost * (int) $bp, 'no coin more than its diamonds are worth');
        $this->assertSame($excess, $cost + $carried, 'every diamond is paid for or carried');
        $this->assertSame(intdiv($excess * (int) $bp, 10000), $coins);
    }
}
