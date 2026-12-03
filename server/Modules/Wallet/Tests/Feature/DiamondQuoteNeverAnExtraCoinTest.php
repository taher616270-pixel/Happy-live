<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\ConvertRates;
use Tests\TestCase;

/**
 * `wallet.diamond_quote`, by property (Youssef's probe, kept): exact floor of coins, the least cost, never a coin more than the diamonds are worth, from 0 to 9e15,
 * a bad stored percent is no price, hostile inputs are refused, and the ordinary numbers read as before the bcmath change.
 */
class DiamondQuoteNeverAnExtraCoinTest extends TestCase
{
    use DatabaseTransactions;

    private function setBp(?string $bp): void
    {
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::DIAMOND))->delete();
        if ($bp !== null) {
            DB::table('settings')->insert(['key' => ConvertRates::key(ConvertRates::DIAMOND), 'value' => $bp, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_property_exact_floor_and_least_cost_never_extra_coin(): void
    {
        (new CoinRate())->change(10000, '10000', 1);
        mt_srand(7);
        $ds = [0, 1, 2, 9999, 10000, 10001, 999_999_999_999, 2**53, 9_223_372_036_854_775_807 > 9e15 ? 9_000_000_000_000_000 : 1, 8_999_999_999_999_999, 922_337_203_685_477, 922_337_203_685_478, 1_000_000_000_000_000];
        for ($i = 0; $i < 40; $i++) { $ds[] = mt_rand(0, 9_000_000_000_000_000 >> 1) * 2 + mt_rand(0, 1); }
        $ds = array_filter($ds, fn ($d) => $d <= 9_000_000_000_000_000);
        foreach ([1, 2, 3333, 5000, 7777, 9999, 10000, 8000] as $bp) {
            $this->setBp((string) $bp);
            foreach ($ds as $d) {
                $q = FeatureCalls::call('wallet.diamond_quote', 'X', (int) $d);
                $exactCoins = bcdiv(bcmul((string) $d, (string) $bp), '10000', 0);
                $this->assertSame($exactCoins, (string) $q['coins'], "coins d=$d bp=$bp");
                $this->assertTrue($q['cost'] >= 0 && $q['cost'] <= $d, "cost<=d d=$d bp=$bp");
                // never a coin more than the diamonds paid are worth
                $this->assertTrue(bccomp(bcmul((string) $q['coins'], '10000'), bcmul((string) $q['cost'], (string) $bp)) <= 0, "no free coin d=$d bp=$bp cost={$q['cost']}");
                // and the cost is the least that buys them
                if ($q['coins'] > 0) {
                    $this->assertTrue(bccomp(bcmul((string) ($q['cost'] - 1), (string) $bp), bcmul((string) $q['coins'], '10000')) < 0, "least cost d=$d bp=$bp");
                } else {
                    $this->assertSame(0, $q['cost']);
                }
            }
        }
    }

    public function test_bad_stored_percent_is_no_price(): void
    {
        foreach (['0', '10001', '-5', 'abc', '8000.5', '99999999999999999999', ''] as $bp) {
            $this->setBp($bp);
            $this->assertNull(FeatureCalls::call('wallet.diamond_quote', 'X', 1000), "bp=[$bp]");
        }
    }

    public function test_hostile_inputs(): void
    {
        $this->setBp('8000');
        foreach ([-1, PHP_INT_MIN, PHP_INT_MAX, 9_000_000_000_000_001, 1.0, 0.0, NAN, INF, '5', '', null, false, true, [5], new \stdClass, '1e3', ' 5'] as $bad) {
            try { FeatureCalls::call('wallet.diamond_quote', 'X', $bad); $this->fail('accepted ' . var_export($bad, true)); } catch (\InvalidArgumentException) { $this->assertTrue(true); }
        }
    }

    public function test_old_path_same_for_ordinary_numbers(): void
    {
        (new CoinRate())->change(10000, '10000', 1);
        foreach ([1, 3333, 7777, 8000, 9999] as $bp) {
            $this->setBp((string) $bp);
            foreach ([0, 1, 7, 99, 10_000, 123_456, 99_999_999, 2_000_000_000, 400_000_000_000] as $d) {
                $coins = intdiv($d * $bp, 10000);
                $cost = $coins === 0 ? 0 : intdiv($coins * 10000 + $bp - 1, $bp);
                $this->assertSame(['coins' => $coins, 'cost' => min($cost, $d), 'rate_n' => 10000, 'bp' => $bp], \Modules\Wallet\Support\UserDiamondRate::quote($d), "d=$d bp=$bp");
            }
        }
    }
}
