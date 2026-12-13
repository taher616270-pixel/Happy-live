<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use App\Services\Settings\SensitiveKeyGuard;
use RuntimeException;

/**
 * Pins the behavior of the money-cluster functions moved out of
 * App\Helpers\Common into App\Services\Settings\SensitiveKeyGuard and
 * Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService (stage 09,
 * refactor/s09-common-split-3), called through the stable Common:: delegates
 * every existing caller still uses.
 */
class MoneyClusterCommonDelegatesTest extends RegressionTestCase
{
    public function test_money_key_write_allowed_is_false_by_default(): void
    {
        $this->assertFalse(SensitiveKeyGuard::$guardedKeyWriteAllowed);
    }

    public function test_with_money_key_write_flips_the_flag_only_during_the_callback(): void
    {
        $this->assertFalse(SensitiveKeyGuard::$guardedKeyWriteAllowed);

        $sawDuring = null;
        $result = Common::withGuardedKeyWrite(function () use (&$sawDuring) {
            $sawDuring = SensitiveKeyGuard::$guardedKeyWriteAllowed;
            return 'ok';
        });

        $this->assertTrue($sawDuring, 'The flag must be true while the callback runs.');
        $this->assertSame('ok', $result, 'withGuardedKeyWrite must return the callback result.');
        $this->assertFalse(
            SensitiveKeyGuard::$guardedKeyWriteAllowed,
            'The flag must be reset after a successful callback.'
        );
    }

    public function test_with_money_key_write_resets_the_flag_even_when_the_callback_throws(): void
    {
        $this->assertFalse(SensitiveKeyGuard::$guardedKeyWriteAllowed);

        try {
            Common::withGuardedKeyWrite(function () {
                throw new RuntimeException('boom');
            });
            $this->fail('Expected the exception to propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertFalse(
            SensitiveKeyGuard::$guardedKeyWriteAllowed,
            'A throwing callback must not leave the money-write gate stuck open.'
        );
    }

    public function test_get_target_usd_at_rate_divides_by_the_explicit_rate_and_rounds_down(): void
    {
        // 1000 diamonds at rate 100 diamonds/USD => 10 USD, 50% share => 5.00
        $this->assertSame(5.0, \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsdAtRate(1000, 50, 100));

        // Rounds DOWN to 2 decimals (floor, not standard rounding): 1/3 USD * 100% = 0.333...
        $this->assertSame(0.33, \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsdAtRate(1, 100, 3));

        // 2/3 = 0.6666... is the case that actually distinguishes floor from
        // standard rounding: floor(66.66...)/100 = 0.66, but round() would
        // give 0.67. A test using only values that floor and round agree on
        // (like 1/3 above) would not catch a floor -> round regression.
        $this->assertSame(0.66, \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsdAtRate(2, 100, 3));
    }

    public function test_get_max_coins_mirrors_get_target_diamonds_per_usd(): void
    {
        $this->assertSame(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd(), \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getMaxCoins());
    }
}
