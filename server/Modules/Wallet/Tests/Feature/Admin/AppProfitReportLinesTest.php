<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Contracts\CoinRate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\AppProfit\AppProfitReport;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The lines of the App Earnings report that a change could drop without any other test noticing: what "left for you" subtracts, which charges are the app's sales,
 * which ledger legs make a feature row, and which burn legs count as what a feature kept. Each test writes the shape the line is about and reads the DIFFERENCE.
 */
class AppProfitReportLinesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2031-05-15 12:00:00');
        $this->app->instance(CoinRate::class, new class implements CoinRate {
            public function current(): int
            {
                return 100;
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function move(string $class, string $feature, array $one, array $two): void
    {
        $common = ['txn_id' => (string) Str::ulid(), 'unit' => 'coin', 'class' => $class, 'feature' => $feature, 'reason' => 'test', 'counterparty_kind' => 'burn', 'counterparty_ref' => 'test', 'created_at' => '2031-05-10 10:00:00'];
        DB::table(CoinLedger::TABLE)->insert(array_merge($common, ['leg_no' => 1, 'user_id' => null, 'account_ref' => null], $one));
        DB::table(CoinLedger::TABLE)->insert(array_merge($common, ['leg_no' => 2, 'user_id' => null, 'account_ref' => null], $two));
    }

    private function delta(callable $change): array
    {
        $before = AppProfitReport::build(now());
        $change();

        return [$before, AppProfitReport::build(now())];
    }

    private function feature(array $report, string $slug): ?array
    {
        return collect($report['features'])->firstWhere('slug', $slug);
    }

    public function test_left_for_you_is_the_net_less_what_is_owed_when_something_is_owed_and_a_pending_withdrawal_is_counted_once(): void
    {
        DB::table('charges')->insert(['charger_id' => 1, 'user_type' => 'user', 'charger_type' => 'dash', 'usd' => 500, 'amount' => 50000, 'user_id' => 1, 'created_at' => '2031-05-03 10:00:00', 'updated_at' => '2031-05-03 10:00:00']);
        $before = AppProfitReport::build(now());
        $u = DB::table('users')->insertGetId(['name' => 'owed', 'uid' => 'OWL' . random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now(), 'exchange_diamonds' => 0, 'coin_balance' => 0, ...NewGiftFlag::zero()]);
        // 200 earned, 20 paid out, 50 held for a pending withdrawal: 180 is owed, the 50 is INSIDE it
        DB::table('users_wallets')->insert(['user_id' => $u, 'balance' => 200, 'cut_amount' => 20, 'pending_amount' => 50, 'created_at' => now(), 'updated_at' => now()]);
        $after = AppProfitReport::build(now());

        $this->assertSame(180.0, round($after['cards']['owed'] - $before['cards']['owed'], 2), 'the pending 50 is inside the 180, not on top of it');
        $this->assertSame(-180.0, round($after['cards']['left'] - $before['cards']['left'], 2), 'left falls by exactly what is owed');
        $this->assertSame(round($after['cards']['total']['net'] - $after['cards']['owed'], 2), $after['cards']['left'], 'left = net - owed, a minus and not a plus');
    }

    public function test_only_the_admins_sales_of_coins_are_income_not_another_kind_of_charge(): void
    {
        $row = fn (string $type, int $usd, int $amount) => DB::table('charges')->insert(['charger_id' => 1, 'user_type' => 'user', 'charger_type' => $type, 'usd' => $usd, 'amount' => $amount, 'user_id' => 1, 'created_at' => '2031-05-03 10:00:00', 'updated_at' => '2031-05-03 10:00:00']);
        $monthOf = fn (array $r): array => collect($r['months'])->firstWhere('key', '2031-05') ?? ['coins_sold' => 0.0];

        [$b, $a] = $this->delta(function () use ($row) {
            // other kinds of rows of the same table carry dollars too (a charge agent, an adjustment): none of them is the app's own sale
            $row('agent', 900, 90000);
            $row('adjustment', 400, 40000);
            $row('dash', 70, 7000);
        });

        $this->assertSame(70.0, round($a['cards']['month']['income'] - $b['cards']['month']['income'], 2), 'only the dash row is income');
        $this->assertSame(70.0, round($a['cards']['total']['income'] - $b['cards']['total']['income'], 2));
        $this->assertSame(7000.0, round($monthOf($a)['coins_sold'] - $monthOf($b)['coins_sold'], 2), 'and only its coins are the coins sold');
    }

    public function test_the_wallets_own_lines_never_make_a_feature_row_even_on_a_feature_or_mint_account(): void
    {
        [$b, $a] = $this->delta(function () {
            // lines the wallet wrote itself (feature wallet) on a feature account and on a mint account, in classes that are not among the excluded ones
            $this->move('transfer', 'wallet', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -800], ['account_kind' => 'feature', 'account_ref' => 'pool:x', 'amount' => 800]);
            $this->move('mint_free', 'wallet', ['account_kind' => 'user', 'user_id' => 1, 'amount' => 300], ['account_kind' => 'mint', 'account_ref' => 'reward', 'amount' => -300]);
        });

        $this->assertNull($this->feature($a, 'wallet'), 'the wallet is not a row of the profit and loss table');
        $this->assertSame(array_column($b['features'], 'slug'), array_column($a['features'], 'slug'));
    }

    public function test_a_burn_leg_is_what_a_feature_kept_only_when_its_class_is_burn_final(): void
    {
        [$b, $a] = $this->delta(function () {
            // the burn side of a claim, of a partner share and of an adjustment is not what a feature kept
            $this->move('burn_claim', 'vip', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -300], ['account_kind' => 'burn', 'account_ref' => 'claim', 'amount' => 300]);
            $this->move('burn_partner', 'vip', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -200], ['account_kind' => 'burn', 'account_ref' => 'partner', 'amount' => 200]);
            $this->move('burn_adjust', 'vip', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -100], ['account_kind' => 'burn', 'account_ref' => 'adjust', 'amount' => 100]);
        });
        $this->assertNull($this->feature($a, 'vip'), 'no burn leg of another class makes a row, or a figure, for the feature');
        $this->assertSame(array_column($b['features'], 'slug'), array_column($a['features'], 'slug'));

        [$b, $a] = $this->delta(function () {
            // the feature account lost 400 and the app kept 400 out of it: the burn_final burn leg IS the keep
            $this->move('burn_final', 'vip', ['account_kind' => 'feature', 'account_ref' => 'vip', 'amount' => -400], ['account_kind' => 'burn', 'account_ref' => 'lucky_app_profit', 'amount' => 400]);
        });
        $vip = $this->feature($a, 'vip');
        $this->assertSame([400, 400, 0], [$vip['in_m'], $vip['out_m'], $vip['net_m']], 'the keep is on the in side, the loss of the account on the out side');
    }
}
