<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Contracts\CoinRate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Modules\Wallet\Support\AppProfit\AppProfitReport;
use Tests\TestCase;

/**
 * Every figure of the App Earnings page equals the lines of the ledger it is read from: the test writes real ledger lines (the two legs of a movement, as
 * the writers do), reads the report before and after and checks the DIFFERENCE, so lines that were already in the database never decide the result.
 * The coin price is fixed at 100 coins = $1.
 */
class AppProfitReportTest extends TestCase
{
    use DatabaseTransactions;

    private const NOW = '2031-05-15 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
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

    /** one movement: leg 1 (the account) and leg 2 (the other side, the amount reversed), both of the same class, feature and unit */
    private function move(string $unit, string $class, string $feature, array $one, array $two, string $at = '2031-05-10 10:00:00', ?array $meta = null, ?int $usdValue = null): void
    {
        $common = ['txn_id' => (string) Str::ulid(), 'unit' => $unit, 'class' => $class, 'feature' => $feature, 'reason' => 'test', 'counterparty_kind' => 'burn', 'counterparty_ref' => 'test', 'created_at' => $at,
            'meta' => $meta === null ? null : json_encode($meta), 'usd_value' => $usdValue];
        DB::table(CoinLedger::TABLE)->insert(array_merge($common, ['leg_no' => 1, 'user_id' => null, 'account_ref' => null], $one));
        DB::table(CoinLedger::TABLE)->insert(array_merge($common, ['leg_no' => 2, 'user_id' => null, 'account_ref' => null, 'usd_value' => null], $two));
    }

    private function delta(callable $change): array
    {
        $before = AppProfitReport::build(now());
        $change();
        $after = AppProfitReport::build(now());

        return [$before, $after];
    }

    private function source(array $report, string $key): array
    {
        return collect($report['sources'])->firstWhere('key', $key);
    }

    public function test_each_deleted_account_kind_is_its_own_profit_line_valued_from_its_ledger_line(): void
    {
        [$b, $a] = $this->delta(function () {
            // a user's coins (500 coins, valued 5 dollars on the line) and a user's dollars (2.5 dollars)
            $this->move('coin', 'burn_forfeit', 'wallet', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -500], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 500], meta: ['feature' => 'wallet'], usdValue: 50000);
            $this->move('usd', 'burn_forfeit', 'wallet', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -25000], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 25000], meta: ['feature' => 'wallet']);
            // an agency (2 dollars), a BD (1 dollar) and a charge agency (3 dollars), the account of the entity itself
            $this->move('usd', 'burn_forfeit', 'wallet', ['account_kind' => 'agency', 'account_ref' => '7', 'amount' => -20000], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 20000], meta: ['feature' => 'agencies']);
            $this->move('usd', 'burn_forfeit', 'wallet', ['account_kind' => 'bd', 'account_ref' => '8', 'amount' => -10000], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 10000], meta: ['feature' => 'bd']);
            $this->move('usd', 'burn_forfeit', 'wallet', ['account_kind' => 'agency', 'account_ref' => '9', 'amount' => -30000], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 30000], meta: ['feature' => 'payment_gateways']);
        });

        $this->assertSame(7.5, round($this->source($a, 'forfeit_users')['month'] - $this->source($b, 'forfeit_users')['month'], 2));
        $this->assertSame(2.0, round($this->source($a, 'forfeit_agencies')['month'] - $this->source($b, 'forfeit_agencies')['month'], 2));
        $this->assertSame(1.0, round($this->source($a, 'forfeit_bds')['month'] - $this->source($b, 'forfeit_bds')['month'], 2));
        $this->assertSame(3.0, round($this->source($a, 'forfeit_charge_agencies')['total'] - $this->source($b, 'forfeit_charge_agencies')['total'], 2));
    }

    public function test_the_lucky_margin_is_the_burn_to_lucky_app_profit_and_the_withdrawal_fee_is_its_own_line(): void
    {
        [$b, $a] = $this->delta(function () {
            $this->move('coin', 'burn_final', 'lucky_gifts', ['account_kind' => 'feature', 'account_ref' => 'pool:lucky', 'amount' => -1000], ['account_kind' => 'burn', 'account_ref' => 'lucky_app_profit', 'amount' => 1000]);
            // a withdrawal of 10 dollars net with a 0.5 fee: the cash that left is the net, the fee is the app's
            $this->move('usd', 'withdraw_paid', 'withdrawal', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -105000], ['account_kind' => 'burn', 'account_ref' => 'withdrawal', 'amount' => 100000]);
            $this->move('usd', 'withdraw_fee', 'withdrawal', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -5000], ['account_kind' => 'feature', 'account_ref' => 'withdrawal', 'amount' => 5000]);
        });

        $this->assertSame(10.0, round($this->source($a, 'lucky_margin')['month'] - $this->source($b, 'lucky_margin')['month'], 2), '1000 coins at 100 coins = $1');
        $this->assertSame(0.5, round($this->source($a, 'withdraw_fee')['month'] - $this->source($b, 'withdraw_fee')['month'], 2));
        $this->assertSame(10.0, round($a['cards']['month']['out'] - $b['cards']['month']['out'], 2), 'the NEW withdrawals are in the money out (the old table is not the only source)');
        $this->assertSame(10.0, round($a['out_parts']['withdrawals']['t'] - $b['out_parts']['withdrawals']['t'], 2));
        $this->assertSame(10.0, round($a['out_parts']['withdrawals']['m'] - $b['out_parts']['withdrawals']['m'], 2), 'and the month beside it');
    }

    public function test_a_feature_that_keeps_coins_in_its_own_account_is_its_net_and_a_feature_is_never_counted_twice(): void
    {
        $net = fn (array $r, string $slug): array => collect($r['features'])->firstWhere('slug', $slug) ?? ['in_m' => 0, 'out_m' => 0, 'net_m' => 0, 'in_t' => 0, 'out_t' => 0, 'net_t' => 0];
        [$b, $a] = $this->delta(function () {
            // a box: senders pay 1000 into feature:lucky_box, winners get 700 back: the box's profit is 300
            $this->move('coin', 'transfer', 'lucky_box', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -1000], ['account_kind' => 'feature', 'account_ref' => 'lucky_box', 'amount' => 1000], meta: null);
            $this->move('coin', 'transfer', 'lucky_box', ['account_kind' => 'user', 'user_id' => 2, 'amount' => 700], ['account_kind' => 'feature', 'account_ref' => 'lucky_box', 'amount' => -700]);
            // a reward a feature pays: the mint side gives 400 coins, that is the feature's expense
            $this->move('coin', 'mint_free', 'daily_gift', ['account_kind' => 'user', 'user_id' => 3, 'amount' => 400], ['account_kind' => 'mint', 'account_ref' => 'reward', 'amount' => -400]);
            // lucky gifts: bet 1000 and win 600 on the pool; the app cut 100 leaves the pool to the burn
            $this->move('coin', 'transfer', 'lucky_gifts', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -1000], ['account_kind' => 'feature', 'account_ref' => 'pool:lucky', 'amount' => 1000]);
            $this->move('coin', 'transfer', 'lucky_gifts', ['account_kind' => 'user', 'user_id' => 1, 'amount' => 600], ['account_kind' => 'feature', 'account_ref' => 'pool:lucky', 'amount' => -600]);
            $this->move('coin', 'burn_final', 'lucky_gifts', ['account_kind' => 'feature', 'account_ref' => 'pool:lucky', 'amount' => -100], ['account_kind' => 'burn', 'account_ref' => 'lucky_app_profit', 'amount' => 100]);
            // a sale and a give-up are not a feature's: nothing of them reaches any feature
            $this->move('coin', 'mint_paid', 'wallet', ['account_kind' => 'user', 'user_id' => 1, 'amount' => 5000], ['account_kind' => 'mint', 'account_ref' => 'sale', 'amount' => -5000]);
        });

        $box = $net($a, 'lucky_box');
        $this->assertSame(300, $box['net_m'] - $net($b, 'lucky_box')['net_m']);
        $this->assertSame(-400, $net($a, 'daily_gift')['net_m'] - $net($b, 'daily_gift')['net_m']);
        $this->assertSame(400, $net($a, 'daily_gift')['out_m'] - $net($b, 'daily_gift')['out_m']);
        // lucky gifts: the pool kept 1000 - 600 - 100, plus the 100 the app kept = 400 = the bets minus the wins
        $this->assertSame(400, $net($a, 'lucky_gifts')['net_m'] - $net($b, 'lucky_gifts')['net_m']);
        $this->assertSame(0, $net($a, 'wallet')['net_m'], 'the wallet\'s own sale is not a feature');
        $this->move('coin', 'burn_final', 'vip', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -100], ['account_kind' => 'feature', 'account_ref' => 'vip', 'amount' => 100]);
        $this->assertSame('VIP', collect(AppProfitReport::build(now())['features'])->firstWhere('slug', 'vip')['name'], 'VIP is written in capitals');
        $slugs = array_column($a['features'], 'slug');
        $this->assertSame($slugs, array_values(array_unique($slugs)), 'one row per feature');
    }

    public function test_the_net_line_above_the_table_equals_the_net_card_and_what_the_app_kept_is_apart_from_it(): void
    {
        DB::table('charges')->insert(['charger_id' => 1, 'user_type' => 'user', 'charger_type' => 'dash', 'usd' => 70, 'amount' => 7000, 'user_id' => 1, 'created_at' => '2031-05-03 10:00:00', 'updated_at' => '2031-05-03 10:00:00']);
        $this->move('usd', 'withdraw_paid', 'withdrawal', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -105000], ['account_kind' => 'burn', 'account_ref' => 'withdrawal', 'amount' => 100000]);
        $before = AppProfitReport::build(now());

        // what the app kept (a deleted agency, the lucky margin) is listed apart: it moves the list and never the net
        $this->move('usd', 'burn_forfeit', 'wallet', ['account_kind' => 'agency', 'account_ref' => '7', 'amount' => -20000], ['account_kind' => 'burn', 'account_ref' => 'forfeit', 'amount' => 20000], meta: ['feature' => 'agencies']);
        $this->move('coin', 'burn_final', 'lucky_gifts', ['account_kind' => 'feature', 'account_ref' => 'pool:lucky', 'amount' => -1000], ['account_kind' => 'burn', 'account_ref' => 'lucky_app_profit', 'amount' => 1000]);
        $after = AppProfitReport::build(now());

        $this->assertSame($before['cards']['month'], $after['cards']['month'], 'the kept lines do not change the net');
        $this->assertSame($before['cards']['total'], $after['cards']['total']);
        $this->assertNotSame(array_sum(array_column($before['sources'], 'month')), array_sum(array_column($after['sources'], 'month')), 'they move the list');
        $this->assertNotContains('unclassified', array_column($after['sources'], 'key'), 'no plug line makes the list add up to the net');

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = view('wallet::reports.app_profit', ['report' => $after])->render();
            $this->assertSame(1, preg_match('#id="net-equation">(.*?)</div>#s', $html, $m), "{$locale}: the net line is on the page");
            $text = html_entity_decode(strip_tags(str_replace(["\u{2066}", "\u{2069}"], '', $m[1])));
            foreach (['month', 'total'] as $span) {
                $c = $after['cards'][$span];
                $net = ($c['net'] < 0 ? '−' : '+') . '$' . number_format(abs($c['net']), 2);
                $this->assertStringContainsString('$' . number_format($c['income'], 2), $text, "{$locale} {$span}: the sales of the card");
                $this->assertStringContainsString('$' . number_format($c['out'], 2), $text, "{$locale} {$span}: the withdrawals of the card");
                $this->assertStringContainsString($net, $text, "{$locale} {$span}: the net of the card");
            }
            $this->assertStringNotContainsString('id="sources-total"', $html, 'no total row under the kept lines');
        }
        app()->setLocale('en');
    }

    public function test_the_page_reads_all_months_in_a_fixed_number_of_queries(): void
    {
        DB::enableQueryLog();
        $report = AppProfitReport::build(now());
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(AppProfitReport::MONTHS, $report['months']);
        $this->assertLessThanOrEqual(35, $count, 'a fixed number of grouped reads, not one per month per source');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $more = AppProfitReport::build(now()->addYears(3));
        $this->assertSame($count, count(DB::getQueryLog()), 'the number of queries does not depend on the date');
        DB::disableQueryLog();
        $this->assertNotNull($more['month']);
    }

    public function test_what_is_owed_counts_the_dollars_and_the_diamonds_and_the_pending_withdrawal_only_inside_them(): void
    {
        $before = AppProfitReport::build(now());
        $user = DB::table('users')->insertGetId(['name' => 'owed', 'uid' => 'OW' . random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now(), 'exchange_diamonds' => 20000, 'coin_balance' => 700]);
        DB::table('users_wallets')->insert(['user_id' => $user, 'balance' => 60, 'cut_amount' => 10, 'pending_amount' => 20, 'created_at' => now(), 'updated_at' => now()]);
        // a pending withdrawal (old table: 15 dollars, new add-on table: 10 dollars when it is installed)
        DB::table('user_withdrawals')->insert(['user_id' => $user, 'amount' => 15, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $expectedPending = 15.0;
        if (\Illuminate\Support\Facades\Schema::hasTable('f_withdrawal__requests')) {
            DB::table('f_withdrawal__requests')->insert(['kind_key' => 'user', 'source_id' => $user, 'requester_id' => $user, 'method_id' => 1, 'method_name' => 'x', 'currency' => 'usd', 'gross' => 10, 'rate' => 1, 'payout' => 10, 'fee_percent' => 0, 'fee' => 0, 'net' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $expectedPending += 10.0;
        }
        $after = AppProfitReport::build(now());
        $this->assertSame($expectedPending, round($after['owed']['pending']['total'] - $before['owed']['pending']['total'], 2), 'the pending withdrawals of both systems are reported');

        // 50 dollars held (the 20 pending are inside them, not added) and 20000 diamonds at 100 per dollar = 200 dollars
        $this->assertSame(250.0, round($after['cards']['owed'] - $before['cards']['owed'], 2));
        $this->assertSame(50.0, round($after['owed']['dollars']['hosts'] - $before['owed']['dollars']['hosts'], 2));
        $this->assertSame(700, $after['owed']['coins']['users'] - $before['owed']['coins']['users'], 'coins are reported apart');
        $this->assertSame(0.0, round($after['cards']['owed'] - $before['cards']['owed'] - 250.0, 2), 'coins are not cash owed');
        $this->assertTrue(collect($after['owed']['top'])->contains(fn ($t) => $t['id'] === $user && $t['held'] === 50.0));
    }

    public function test_the_coins_sold_of_a_month_are_the_coins_of_its_sales_and_what_is_left_is_the_net_less_what_is_owed(): void
    {
        $before = AppProfitReport::build(now());
        DB::table('charges')->insert(['charger_id' => 1, 'user_type' => 'user', 'charger_type' => 'dash', 'usd' => 40, 'amount' => 400000, 'user_id' => 1, 'created_at' => '2031-05-03 10:00:00', 'updated_at' => '2031-05-03 10:00:00']);
        // a deduction row (no dollars, negative coins) is not a sale
        DB::table('charges')->insert(['charger_id' => 1, 'user_type' => 'user', 'charger_type' => 'dash', 'usd' => 0, 'amount' => -5000, 'user_id' => 1, 'created_at' => '2031-05-03 11:00:00', 'updated_at' => '2031-05-03 11:00:00']);
        $payee = DB::table('users')->insertGetId(['name' => 'w', 'uid' => 'W' . random_int(1000000, 9999999), ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_withdrawals')->insert(['user_id' => $payee, 'amount' => 12, 'status' => 'approved', 'created_at' => '2031-05-04 10:00:00', 'updated_at' => '2031-05-04 10:00:00']);
        $after = AppProfitReport::build(now());

        $this->assertSame(400000.0, $after['months'][0]['coins_sold'] - $before['months'][0]['coins_sold']);
        $this->assertSame(28.0, round($after['cards']['total']['net'] - $before['cards']['total']['net'], 2));
        $this->assertSame(round($after['cards']['total']['net'] - $after['cards']['owed'], 2), $after['cards']['left'], 'left for you = the net since the first day less what is owed today');
        $this->assertSame('2031-05', $after['month']);
        $this->assertLessThanOrEqual('2031-05', $after['since']);
    }

    public function test_the_page_draws_five_cards_the_period_the_units_and_none_of_the_internal_words_and_a_zero_is_plain(): void
    {
        $this->move('coin', 'burn_final', 'vip', ['account_kind' => 'user', 'user_id' => 1, 'amount' => -100], ['account_kind' => 'feature', 'account_ref' => 'vip', 'amount' => 100]);
        $this->move('coin', 'mint_free', 'daily_gift', ['account_kind' => 'user', 'user_id' => 3, 'amount' => 400], ['account_kind' => 'mint', 'account_ref' => 'reward', 'amount' => -400]);
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = view('wallet::reports.app_profit', ['report' => AppProfitReport::build(now())])->render();

            foreach (['card-income', 'card-out', 'card-net', 'card-owed', 'card-left', 'app-earned-period'] as $id) {
                $this->assertStringContainsString('id="' . $id . '"', $html, "{$locale}: {$id}");
            }
            $this->assertStringContainsString('VIP', $html);
            $this->assertStringContainsString(__('wallet::admin.coins_unit'), $html, 'the coins carry their unit');
            foreach (['Before the ledger', 'Feature tables', 'before the add-on', '>Ledger<'] as $internal) {
                $this->assertStringNotContainsString($internal, $html, 'no internal wording on the owner\'s page');
            }
            $this->assertDoesNotMatchRegularExpression('/[+−]\$0\.00/u', $html, 'a zero is plain, with no sign');
        }
        app()->setLocale('en');
    }
}
