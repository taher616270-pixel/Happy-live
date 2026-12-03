<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\LedgerKey;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\ConvertRates;
use Tests\TestCase;

/**
 * `wallet.diamond_quote` (diamonds): the coins a number of diamonds buy at the user's own exchange price. Whole numbers only, bigint safe up to
 * 9e15 (no float, no wrapped integer), and it never writes.
 */
class DiamondQuoteCallTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (new CoinRate())->change(10000, '10000', 1);
        $this->setBp('8000');
    }

    private function setBp(?string $bp): void
    {
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->delete();
        if ($bp !== null) {
            DB::table('settings')->insert(['key' => ConvertRates::key(ConvertRates::DIAMOND), 'value' => $bp, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    private function quote(mixed $diamonds): ?array
    {
        return FeatureCalls::call('wallet.diamond_quote', 'NOT REGISTERED', $diamonds);
    }

    public function test_the_wallet_answers_the_call(): void
    {
        $this->assertSame('wallet', FeatureCalls::registered()['wallet.diamond_quote'] ?? null);
    }

    public function test_ten_thousand_diamonds_at_eighty_percent_are_eight_thousand_coins(): void
    {
        $this->assertSame(['coins' => 8000, 'cost' => 10000, 'rate_n' => 10000, 'bp' => 8000], $this->quote(10000));
    }

    public function test_the_rest_stays_with_the_user_and_the_price_is_floored(): void
    {
        $this->setBp('3333');

        $q = $this->quote(10);

        $this->assertSame(3, $q['coins'], 'floor: 3.333 coins pay 3');
        $this->assertSame(10, $q['cost'], '3 coins need 9.0009 diamonds: the least whole number that buys them');
        $this->assertSame(0, $this->quote(1)['coins']);
        $this->assertSame(0, $this->quote(1)['cost']);
        $this->assertSame(0, $this->quote(0)['coins']);
    }

    public function test_the_price_follows_the_setting(): void
    {
        $this->setBp('5000');
        $this->assertSame(500, $this->quote(1000)['coins']);

        $this->setBp('10000');
        $this->assertSame(1000, $this->quote(1000)['coins']);
    }

    public function test_it_is_the_same_price_the_exchange_uses(): void
    {
        $this->setBp('7777');

        $this->assertSame(\Modules\Wallet\Support\UserDiamondRate::quote(123456), $this->quote(123456));
    }

    public function test_big_numbers_are_exact_up_to_nine_quadrillion(): void
    {
        $max = LedgerKey::MAX_COINS_PER_CALL;
        $this->assertSame(9_000_000_000_000_000, $max);

        $this->setBp('10000');
        $this->assertSame(['coins' => $max, 'cost' => $max, 'rate_n' => 10000, 'bp' => 10000], $this->quote($max));

        $this->setBp('9999');
        $q = $this->quote($max);
        // 9e15 x 9999 / 10000 = 8,999,100,000,000,000 exactly; a 64-bit multiply (9e15 x 9999 = 9e19) would have wrapped
        $this->assertSame(8_999_100_000_000_000, $q['coins']);
        $this->assertSame($max, $q['cost']);

        $this->setBp('1');
        $q = $this->quote($max);
        $this->assertSame(900_000_000_000, $q['coins']);
        $this->assertSame($max, $q['cost']);
    }

    public function test_a_hundred_billion_diamonds_are_exact(): void
    {
        $this->setBp('8000');

        $this->assertSame(80_000_000_000, $this->quote(100_000_000_000)['coins']);
    }

    public function test_no_percent_set_means_no_price(): void
    {
        $this->setBp(null);

        $this->assertNull($this->quote(1000));
    }

    public function test_a_negative_float_string_null_or_too_large_amount_is_refused(): void
    {
        foreach ([-1, -9_000_000_000_000_000, 1.5, 100.0, '100', null, true, [], LedgerKey::MAX_COINS_PER_CALL + 1] as $bad) {
            try {
                $this->quote($bad);
                $this->fail('accepted ' . var_export($bad, true));
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('wallet.diamond_quote', $e->getMessage());
            }
        }
    }

    public function test_the_rate_helper_itself_refuses_a_negative_amount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ConvertRates::diamondQuote(-5);
    }

    public function test_it_writes_nothing(): void
    {
        $logs = DB::table('user_coin_logs')->count();
        $ledger = DB::table('f_wallet__coin_ledger')->count();

        $this->quote(5000);

        $this->assertSame($logs, DB::table('user_coin_logs')->count());
        $this->assertSame($ledger, DB::table('f_wallet__coin_ledger')->count());
    }
}
