<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\Wallet\Support\ChargeCoins;
use PHPUnit\Framework\TestCase;

/**
 * meow-live-backend#601. The coins of a dollars -> coins conversion were `(int) ($amount * $rate)`:
 * 0.57 x 100 = 56.99999999999999 in floating point, so 56 coins were paid for $0.57. The product is taken in decimal
 * (ChargeCoins), which the earnings conversions still use.
 *
 * The admin's charge of a user no longer converts anything (it types a coin count, owner 2026-11-05): its two
 * "credits the exact coins" cases were removed with the dollars, and AdminChargeTakesCoinCountOnlyTest covers the
 * coin-count behaviour.
 */
class AdminChargeDecimalAmountCoinsTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: int}> amount, rate, coins */
    public static function cases(): array
    {
        return [
            '0.57 at 100' => ['0.57', '100', 57],
            '19.99 at 100' => ['19.99', '100', 1999],
            '4.35 at 100' => ['4.35', '100', 435],
            '0.29 at 100' => ['0.29', '100', 29],
            '2.01 at 1000' => ['2.01', '1000', 2010],
            '4.06 at 1000' => ['4.06', '1000', 4060],
            'whole dollars still exact' => ['5', '2', 10],
            'a rate with decimals truncates the exact product' => ['3', '1.5', 4],
        ];
    }

    public static function helperOnlyCases(): array
    {
        return [
            '0.575 at 100' => ['0.575', '100', 57],
            '1.005 at 100' => ['1.005', '100', 100],
        ];
    }

    /** @dataProvider helperOnlyCases */
    public function test_a_third_decimal_is_cut_not_rounded_up(string $amount, string $rate, int $coins): void
    {
        $this->assertSame($coins, ChargeCoins::for($amount, $rate));
        $this->assertSame(-$coins, ChargeCoins::for('-' . $amount, $rate));
    }

    /** @dataProvider cases */
    public function test_the_helper_is_exact_where_float_loses_a_coin(string $amount, string $rate, int $coins): void
    {
        $this->assertSame($coins, ChargeCoins::for($amount, $rate));
        $this->assertSame(-$coins, ChargeCoins::for('-' . $amount, $rate));
    }

    public function test_the_float_product_really_loses_a_coin_on_these_inputs(): void
    {
        // the broken shape the helper cases must generate: if this stops holding they prove nothing
        $this->assertSame(56, (int) (0.57 * 100));
        $this->assertSame(2009, (int) (2.01 * 1000));
    }

    public function test_a_float_input_is_cut_the_same_way(): void
    {
        $this->assertSame(57, ChargeCoins::for(0.575, 100));
        $this->assertSame(-57, ChargeCoins::for(-0.575, 100));
        $this->assertSame(100, ChargeCoins::for(1.005, 100));
        $this->assertSame(57, ChargeCoins::for(0.57, 100.0));
        $this->assertSame(200, ChargeCoins::for(2, '1e2'));
    }
}
