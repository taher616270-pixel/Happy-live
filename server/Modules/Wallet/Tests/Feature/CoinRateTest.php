<?php

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\CoinRate as CoinRatePort;
use App\Exceptions\CoinRateUnavailable;
use App\Support\FeatureCalls;
use App\Support\NullPorts\NullCoinRate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Exceptions\CoinRateNotSet;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * L3a: the coin price N is one port. The wallet binds the real one over the base's Null object (which refuses to answer); the newest row of the
 * append-only history is the price; a change is a whole number typed twice, lowering it is not refused; a new server seeds 10,000 and a server that
 * held a price keeps it.
 */
class CoinRateTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable(CoinRate::TABLE)) {
            $this->fail('f_wallet__coin_rate_history is missing: migration 2026_11_12_120000 has not run on this database');
        }
    }

    private function rate(): CoinRate
    {
        return new CoinRate();
    }

    public function test_the_port_is_bound_to_the_wallet_and_answers_the_newest_row(): void
    {
        $this->assertInstanceOf(CoinRate::class, app(CoinRatePort::class));
        $this->rate()->change(8000, '8000', 1);

        $this->assertSame(8000, app(CoinRatePort::class)->current());
        $this->assertSame(8000, FeatureCalls::call('wallet.coin_rate', 'NOT REGISTERED'));
    }

    public function test_without_the_wallet_the_base_port_refuses_to_answer_and_does_not_guess(): void
    {
        $this->expectException(CoinRateUnavailable::class);
        $this->expectExceptionMessage('not available');

        (new NullCoinRate())->current();
    }

    public function test_an_empty_history_is_not_set_and_never_a_default(): void
    {
        DB::statement('CREATE TEMPORARY TABLE f_wallet__coin_rate_history_empty LIKE ' . CoinRate::TABLE);
        $empty = new class extends CoinRate {
            protected function table(): string
            {
                return 'f_wallet__coin_rate_history_empty';
            }
        };

        try {
            $empty->current();
            $this->fail('an empty history answered a price');
        } catch (CoinRateNotSet $e) {
            $this->assertInstanceOf(CoinRateUnavailable::class, $e);
        } finally {
            DB::statement('DROP TEMPORARY TABLE f_wallet__coin_rate_history_empty');
        }
    }

    public function test_the_history_cannot_be_edited_or_deleted(): void
    {
        $id = (int) DB::table(CoinRate::TABLE)->max('id');
        foreach ([
            fn () => DB::table(CoinRate::TABLE)->where('id', $id)->update(['rate' => 1]),
            fn () => DB::table(CoinRate::TABLE)->where('id', $id)->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('the history accepted a change');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('45000', $e->getCode() . $e->getMessage());
            }
        }
    }

    public function test_a_change_needs_the_same_number_typed_twice_and_a_wrong_one_writes_nothing(): void
    {
        $before = DB::table(CoinRate::TABLE)->count();

        foreach ([['9000', '9001'], ['9000', ''], ['9000', '9000.0']] as [$to, $confirm]) {
            try {
                $this->rate()->change($to, $confirm, 1);
                $this->fail("{$to} / {$confirm} was accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinRate::TABLE)->count());
    }

    public function test_only_a_whole_number_in_range_is_a_price(): void
    {
        foreach ([0, -5, '0', '1.5', '1e3', 'abc', '', '١٢٣', CoinRate::MAX + 1, '99999999999'] as $bad) {
            $this->assertFalse(CoinRate::isValid($bad), var_export($bad, true));
        }
        foreach ([1, '1', '10000', CoinRate::MAX] as $good) {
            $this->assertTrue(CoinRate::isValid($good), var_export($good, true));
        }
    }

    public function test_a_change_writes_who_from_to_mirrors_the_config_and_lowering_is_not_refused(): void
    {
        $this->rate()->change(10000, '10000', 1);

        $up = $this->rate()->change(12000, '12000', 7, 'owner raised it');
        $down = $this->rate()->change(5000, '5000', 7);

        $this->assertSame(['from' => 10000, 'to' => 12000, 'lowered' => false], $up);
        $this->assertSame(['from' => 12000, 'to' => 5000, 'lowered' => true], $down, 'lowering is allowed, and said so');
        $last = DB::table(CoinRate::TABLE)->orderByDesc('id')->first();
        $this->assertSame(5000, (int) $last->rate);
        $this->assertSame(12000, (int) $last->previous_rate);
        $this->assertSame(7, (int) $last->changed_by);
        $this->assertSame('5000', DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->value('value'), 'the readers of the config name see the same price');
        $this->assertSame(5000, (new CoinRate())->current());
    }

    public function test_a_typed_change_takes_only_plain_whole_digits(): void
    {
        $before = DB::table(CoinRate::TABLE)->count();
        foreach (['1e3', '１２３', '12.5', ' 12', '0x10', '+12', '-12', '', '10000000000'] as $bad) {
            try {
                $this->rate()->change($bad, $bad, 1);
                $this->fail(var_export($bad, true) . ' was accepted as a price');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, DB::table(CoinRate::TABLE)->count());
    }

    public function test_a_change_is_seen_at_once_by_a_reader_of_the_config_by_name(): void
    {
        \App\Helpers\Common::getConfig(CoinRate::CONFIG_KEY);
        $this->rate()->change(4321, '4321', 1);

        $this->assertEquals(4321, \App\Helpers\Common::getConfig(CoinRate::CONFIG_KEY), 'the cached config list was dropped with the change');
    }

    public function test_the_migration_leaves_the_config_row_equal_to_the_newest_price(): void
    {
        $this->rate()->change(7000, '7000', 1);
        DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->update(['value' => '7000.00']);

        (require base_path('Modules/Wallet/Database/Migrations/2026_11_12_120000_create_the_coin_rate_history_table.php'))->up();

        $this->assertSame('7000', (string) DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->value('value'));
    }

    public function test_the_same_price_typed_again_mends_a_config_that_drifted_without_a_new_history_row(): void
    {
        $this->rate()->change(7777, '7777', 1);
        DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->update(['value' => '123']);
        $count = DB::table(CoinRate::TABLE)->count();

        $this->rate()->change(7777, '7777', 1);

        $this->assertSame('7777', (string) DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->value('value'));
        $this->assertSame($count, DB::table(CoinRate::TABLE)->count());
    }

    public function test_the_same_price_again_adds_no_row(): void
    {
        $this->rate()->change(7777, '7777', 1);
        $count = DB::table(CoinRate::TABLE)->count();

        $this->rate()->change(7777, '7777', 1);

        $this->assertSame($count, DB::table(CoinRate::TABLE)->count());
    }

    public function test_a_server_that_held_a_price_keeps_it_and_a_new_one_is_seeded_with_ten_thousand(): void
    {
        $this->assertSame(7000, CoinRate::firstRate('7000'));
        $this->assertSame(7000, CoinRate::firstRate(' 7000 '));
        $this->assertSame(10000, CoinRate::firstRate(null), 'no price held: a new server');
        $this->assertSame(100, CoinRate::firstRate('100'), 'the least plausible price is kept');
        $this->assertSame(7000, CoinRate::firstRate('7000.00'));
        $this->assertSame(7000, CoinRate::firstRate('7000.5'), 'a fraction is cut');
        $this->assertSame(10000, CoinRate::firstRate('1e4'));
        $this->assertSame(7000, CoinRate::firstRate('7,000'));
        $this->assertSame(7000, CoinRate::firstRate(7000));
        $this->assertSame(10000, CoinRate::SEED);
    }

    public function test_a_held_value_that_is_no_plausible_price_stops_the_seed_with_its_value_instead_of_being_replaced(): void
    {
        foreach (['10', '99', '0', '-5', '0.5', 'abc', '', '99999999999', '1e20', ['7000']] as $held) {
            try {
                CoinRate::firstRate($held);
                $this->fail(var_export($held, true) . ' was seeded or replaced');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('configs.one_usd_value_in_coins holds', $e->getMessage());
                is_string($held) && $this->assertStringContainsString("'" . $held . "'", $e->getMessage(), 'the message names the value');
            }
        }
    }

    public function test_the_seeder_of_a_new_server_writes_ten_thousand_and_never_touches_a_held_price(): void
    {
        DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->delete();
        (new \Modules\Wallet\Database\Seeders\CoinRateConfigSeeder())->run();
        $this->assertSame('10000', DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->value('value'));

        DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->update(['value' => '7000']);
        (new \Modules\Wallet\Database\Seeders\CoinRateConfigSeeder())->run();
        $this->assertSame('7000', DB::table('configs')->where('name', CoinRate::CONFIG_KEY)->value('value'));
    }
}
