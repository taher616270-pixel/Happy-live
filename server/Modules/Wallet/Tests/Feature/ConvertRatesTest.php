<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Diamonds\UserDiamondExchange;
use Modules\Wallet\Support\ConvertRates;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\UserDiamondRate;
use Modules\Wallet\Support\WithdrawalRate;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * L3c: every conversion is a percent of the one coin price N and never above 100%. Dollar -> coins (myself / another user / a shipping agency) and
 * the user diamond exchange; the old prices are seeded into percents once and are never read again.
 */
class ConvertRatesTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        (new CoinRate())->change(10000, '10000', 1);
        $this->setBp(ConvertRates::SELF, null);
        $this->setBp(ConvertRates::USER, null);
        $this->setBp(ConvertRates::AGENT, null);
        $this->setBp(ConvertRates::DIAMOND, null);
    }

    private function setBp(string $destination, ?string $bp): void
    {
        DB::table('settings')->where('key', ConvertRates::key($destination))->delete();
        if ($bp !== null) {
            DB::table('settings')->insert(['key' => ConvertRates::key($destination), 'value' => $bp, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_ninety_percent_of_ten_thousand_gives_nine_thousand_coins_for_a_dollar(): void
    {
        $this->setBp(ConvertRates::USER, '9000');

        $one = ConvertRates::coinsForUsd(1, ConvertRates::USER);

        $this->assertSame(['coins' => 9000, 'rate_n' => 10000, 'bp' => 9000], $one);
        $this->assertSame(4500, ConvertRates::coinsForUsd('0.5', ConvertRates::USER)['coins']);
        $this->assertSame(0, ConvertRates::coinsForUsd('0.0001', ConvertRates::USER)['coins'], 'a fraction of a coin is not paid');
        $this->assertSame(8999, ConvertRates::coinsForUsd('0.9999', ConvertRates::USER)['coins'], 'floor, never a rounding up');
    }

    public function test_a_percent_of_a_new_price_follows_the_price(): void
    {
        $this->setBp(ConvertRates::SELF, '5000');
        (new CoinRate())->change(7000, '7000', 1);

        $this->assertSame(3500, ConvertRates::coinsForUsd(1, ConvertRates::SELF)['coins']);
        $this->assertSame(7000, ConvertRates::coinsForUsd(1, ConvertRates::SELF)['rate_n'], 'the conversion reports the price it used, to be kept on the row');
    }

    public function test_a_destination_with_no_percent_cannot_convert_and_is_never_priced_at_a_default(): void
    {
        $this->assertNull(ConvertRates::coinsForUsd(1, ConvertRates::AGENT));
        $this->assertNull(ConvertRates::coinsPerUsd(ConvertRates::AGENT));
        $this->assertNull(ConvertRates::diamondQuote(100));
        $this->assertNull(UserDiamondRate::perCoin());
        $this->assertNull(WithdrawalRate::of('withdrawal_rate_user_to_agent'));
    }

    public function test_a_percent_above_one_hundred_is_refused_to_set_and_a_stored_one_is_not_used(): void
    {
        foreach ([0, 10001, 20000, -5] as $bad) {
            $this->assertFalse(ConvertRates::isValidBp($bad), (string) $bad);
        }
        $this->assertTrue(ConvertRates::isValidBp(10000));
        $this->assertTrue(ConvertRates::isValidBp(1));
        try {
            ConvertRates::set(ConvertRates::USER, 10001);
            $this->fail('110% was accepted');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->setBp(ConvertRates::USER, '15000');
        $this->assertNull(ConvertRates::bp(ConvertRates::USER), 'a value outside the range is refused, not clamped to 100%');
        $this->assertNull(ConvertRates::coinsForUsd(1, ConvertRates::USER));
    }

    public function test_the_old_dollar_rate_keys_answer_n_times_the_percent_and_the_old_values_are_ignored(): void
    {
        $this->setBp(ConvertRates::SELF, '10000');
        $this->setBp(ConvertRates::USER, '9000');
        DB::table('settings')->updateOrInsert(['key' => 'withdrawal_rate_user_to_user'], ['value' => '99999', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $this->assertSame('10000', WithdrawalRate::of('withdrawal_rate_user_to_self'));
        $this->assertSame('9000', WithdrawalRate::of('withdrawal_rate_user_to_user'));
        $this->assertNull(WithdrawalRate::of('stop_charge'), 'a key that is no conversion answers nothing');
    }

    public function test_ten_thousand_diamonds_at_eighty_percent_give_eight_thousand_coins_and_the_rest_stays(): void
    {
        $this->setBp(ConvertRates::DIAMOND, '8000');

        $this->assertSame(8000, ConvertRates::diamondQuote(10000)['coins']);
        $this->assertSame(10000, ConvertRates::diamondQuote(10000)['cost']);
        $odd = ConvertRates::diamondQuote(13);
        $this->assertSame(10, $odd['coins']);
        $this->assertSame(13, $odd['cost']);
        $this->assertSame(1, ConvertRates::diamondQuote(2)['coins']);
        $this->assertSame(2, ConvertRates::diamondQuote(2)['cost']);
        $this->assertSame(0, ConvertRates::diamondQuote(1)['coins']);
        $this->assertSame(0, ConvertRates::diamondQuote(1)['cost'], 'nothing is taken when no coin is given');
        $this->setBp(ConvertRates::DIAMOND, '5000');
        $this->assertSame(['coins' => 5, 'cost' => 10], array_intersect_key(ConvertRates::diamondQuote(11), ['coins' => 1, 'cost' => 1]), '11 diamonds at 50%: 5 coins cost exactly 10, the 11th stays with the user');
        $this->setBp(ConvertRates::DIAMOND, '8000');
        $this->assertSame(2, ConvertRates::minDiamonds());
        $this->assertSame(2, UserDiamondRate::perCoin());
    }

    public function test_a_quote_never_costs_more_than_offered_nor_gives_more_than_the_percent(): void
    {
        foreach (['1', '3', '3333', '5000', '9999', '10000'] as $bp) {
            $this->setBp(ConvertRates::DIAMOND, $bp);
            foreach ([1, 2, 7, 99, 1000, 123457] as $diamonds) {
                $q = ConvertRates::diamondQuote($diamonds);
                $this->assertLessThanOrEqual($diamonds, $q['cost'], "bp {$bp} diamonds {$diamonds}");
                $this->assertLessThanOrEqual($diamonds * (int) $bp, $q['coins'] * 10000, "bp {$bp} diamonds {$diamonds}: more coins than the percent");
            }
        }
    }

    public function test_the_exchange_keeps_the_price_and_the_percent_it_used_on_its_row(): void
    {
        $this->setBp(ConvertRates::DIAMOND, '8000');
        $id = DB::table('users')->insertGetId(['name' => 'cv-' . uniqid(), 'uid' => 'CV' . random_int(100000, 999999), 'coin_balance' => 0, 'exchange_diamonds' => 10000, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        $r = app(UserDiamondExchange::class)->exchange($id, 10000, 'convert-key-0001');

        $this->assertSame(UserDiamondExchange::OK, $r['status']);
        $this->assertSame(8000, $r['coins']);
        $log = DB::table('f_wallet__diamond_logs')->where('user_id', $id)->first();
        $this->assertEquals(10000, (float) $log->rate_n);
        $this->assertSame(8000, (int) $log->convert_bp);
        $this->assertSame(8000, (int) DB::table('users')->where('id', $id)->value('coin_balance'));
    }

    public function test_the_exchange_writes_the_coin_ledger_line_that_mints_the_coins_against_the_burnt_diamonds_once(): void
    {
        $this->setBp(ConvertRates::DIAMOND, '8000');
        $id = DB::table('users')->insertGetId(['name' => 'cv-' . uniqid(), 'uid' => 'CV' . random_int(100000, 999999), 'coin_balance' => 5, 'exchange_diamonds' => 10000, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        $first = app(UserDiamondExchange::class)->exchange($id, 10000, 'convert-key-0002');
        $again = app(UserDiamondExchange::class)->exchange($id, 10000, 'convert-key-0002');

        $this->assertSame(UserDiamondExchange::OK, $first['status']);
        $this->assertSame(UserDiamondExchange::OK, $again['status'], 'a replay answers the first one');
        $legs = DB::table('f_wallet__coin_ledger')->where('user_id', $id)->get();
        $this->assertCount(1, $legs, 'one coin leg of the user, not two for a replay and not none');
        $this->assertSame(['mint_exchange', 8000, 8005, 'exchange:convert-key-0002'], [$legs[0]->class, (int) $legs[0]->amount, (int) $legs[0]->balance_after, $legs[0]->idempotency_key]);
        $this->assertSame(['exchange', 'exchange'], [$legs[0]->reason, $legs[0]->legacy_type], 'the line is the exchange type, not another that is classified the same');
        $log = DB::table('user_coin_logs')->where('user_id', $id)->where('type', 'exchange')->first();
        $this->assertSame((int) $log->id, (int) $legs[0]->legacy_id, 'the line is tied to the coin log row of the same exchange');
        $other = DB::table('f_wallet__coin_ledger')->where('txn_id', $legs[0]->txn_id)->where('leg_no', 2)->first();
        $this->assertSame(['burn', 'diamonds', -8000], [$other->account_kind, $other->account_ref, (int) $other->amount], 'the opposite side is the burnt diamonds');
    }

    public function test_the_migration_seeds_percents_from_the_old_prices_once(): void
    {
        foreach ([ConvertRates::SELF, ConvertRates::USER, ConvertRates::AGENT, ConvertRates::DIAMOND] as $d) {
            $this->setBp($d, null);
        }
        $old = ['withdrawal_rate_user_to_self' => '10000', 'withdrawal_rate_user_to_user' => '9000', 'withdrawal_rate_user_to_agent' => '8000', 'diamonds_per_coin' => '3'];
        foreach ($old as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->setBp(ConvertRates::USER, '1234');
        Cache::flush();

        (require base_path('Modules/Wallet/Database/Migrations/2026_11_12_130000_convert_rates_become_percents_of_the_coin_price.php'))->up();

        $get = fn (string $d) => DB::table('settings')->where('key', ConvertRates::key($d))->value('value');
        $this->assertSame('10000', $get(ConvertRates::SELF));
        $this->assertSame('1234', $get(ConvertRates::USER), 'a percent already set is never overwritten');
        $this->assertSame('8000', $get(ConvertRates::AGENT));
        $this->assertSame('3333', $get(ConvertRates::DIAMOND), '3 diamonds per coin: rounded DOWN (33.33%), a user never gets more than the old price gave');
        $this->assertSame('9000', DB::table('settings')->where('key', 'withdrawal_rate_user_to_user')->value('value'), 'the old setting stays, unread');
    }

    public function test_a_seeded_percent_never_gives_more_coins_than_the_old_price_did(): void
    {
        (new CoinRate())->change(150, '150', 1);
        foreach ([ConvertRates::SELF, ConvertRates::USER, ConvertRates::AGENT, ConvertRates::DIAMOND] as $d) {
            $this->setBp($d, null);
        }
        foreach (['withdrawal_rate_user_to_self' => '100', 'withdrawal_rate_user_to_user' => '100', 'withdrawal_rate_user_to_agent' => '100', 'diamonds_per_coin' => '7'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();

        (require base_path('Modules/Wallet/Database/Migrations/2026_11_12_130000_convert_rates_become_percents_of_the_coin_price.php'))->up();

        $agent = (int) DB::table('settings')->where('key', ConvertRates::key(ConvertRates::AGENT))->value('value');
        $this->assertSame(6666, $agent, '100 / 150 = 66.666...%: rounded down, not to 6667');
        $this->assertLessThanOrEqual(100.0, 150 * $agent / 10000, 'at most the 100 coins a dollar the old price gave (it was 100.005 when rounded to nearest)');
        $diamond = (int) DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->value('value');
        $this->assertSame(1428, $diamond, '10000 / 7 = 1428.57: down');
        foreach ([7, 70, 700, 7000, 70007] as $diamonds) {
            $this->assertLessThanOrEqual(intdiv($diamonds, 7), intdiv($diamonds * $diamond, 10000), "{$diamonds} diamonds never give more coins than the old 7 per coin");
        }
    }

    public function test_an_old_price_above_the_coin_price_stops_the_migration_with_its_keys_and_values_and_writes_nothing(): void
    {
        foreach ([ConvertRates::SELF, ConvertRates::USER, ConvertRates::AGENT, ConvertRates::DIAMOND] as $d) {
            $this->setBp($d, null);
        }
        foreach (['withdrawal_rate_user_to_self' => '100', 'withdrawal_rate_user_to_user' => '100', 'withdrawal_rate_user_to_agent' => '12000', 'diamonds_per_coin' => '2'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();

        try {
            (require base_path('Modules/Wallet/Database/Migrations/2026_11_12_130000_convert_rates_become_percents_of_the_coin_price.php'))->up();
            $this->fail('a price above the coin price was turned into a percent');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('withdrawal_rate_user_to_agent = 12000', $e->getMessage(), 'the message names the key and its value');
            $this->assertStringContainsString('N = 10000', $e->getMessage());
        }
        foreach ([ConvertRates::SELF, ConvertRates::USER, ConvertRates::AGENT, ConvertRates::DIAMOND] as $d) {
            $this->assertNull(DB::table('settings')->where('key', ConvertRates::key($d))->value('value'), "{$d}: nothing was written, not even the destinations that were fine");
        }
    }

    public function test_the_agent_destination_prices_through_the_old_key_too(): void
    {
        $this->setBp(ConvertRates::AGENT, '7500');
        DB::table('settings')->updateOrInsert(['key' => 'withdrawal_rate_user_to_agent'], ['value' => '99999', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $this->assertSame('7500', WithdrawalRate::of('withdrawal_rate_user_to_agent'), 'N x 75%, the old value is not read');
        $this->assertSame(7500, ConvertRates::coinsForUsd(1, ConvertRates::AGENT)['coins']);
    }

    public function test_an_administrator_without_the_platform_grant_cannot_save_the_conversion_tab(): void
    {
        $roleSlug = 'qa-convert-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        $employee = (int) DB::table('admin_users')->insertGetId(['email' => $roleSlug, 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $employee, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'edit-banner', 'slug' => 'edit-banner-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();
        $this->setBp(ConvertRates::USER, '9000');

        $this->actingAs(\App\Models\Admin::findOrFail($employee), 'admin');
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/convert-rates', [ConvertRates::USER => '10'])->assertForbidden();

        $this->assertSame(9000, ConvertRates::bp(ConvertRates::USER), 'nothing changed');
    }

    public function test_the_conversion_tab_takes_a_percent_with_spaces_around_it(): void
    {
        $this->logInPanelAdministrator();

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/convert-rates', [ConvertRates::USER => ' 85.5 '])->assertOk();

        $this->assertSame(8550, ConvertRates::bp(ConvertRates::USER));
    }

    public function test_the_conversion_tab_is_saved_by_platform_administrators_and_refuses_above_one_hundred(): void
    {
        $this->logInPanelAdministrator();
        $post = fn (array $b) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/convert-rates', $b);

        $post([ConvertRates::USER => '90.5', ConvertRates::DIAMOND => '80'])->assertOk()->assertJsonPath('percents.user', 90.5);
        $this->assertSame(9050, ConvertRates::bp(ConvertRates::USER));
        $this->assertSame(8000, ConvertRates::bp(ConvertRates::DIAMOND));
        foreach (['100.01', '101', '0', '0.00', 'abc', '9,5', '-5', '90.555', ''] as $bad) {
            $post([ConvertRates::USER => $bad])->assertStatus(422);
        }
        $post([ConvertRates::USER => '88', ConvertRates::AGENT => '200'])->assertStatus(422);
        $this->assertSame(9050, ConvertRates::bp(ConvertRates::USER), 'one bad value refuses the whole save');
        $this->assertNull(ConvertRates::bp(ConvertRates::AGENT));
        $post([ConvertRates::SELF => '100'])->assertOk();
        $this->assertSame(10000, ConvertRates::bp(ConvertRates::SELF));
    }
}
