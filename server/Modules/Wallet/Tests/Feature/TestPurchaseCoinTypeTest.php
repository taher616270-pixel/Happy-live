<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Support\CoinLedgerClasses;
use Tests\TestCase;

/**
 * The coins of a store test purchase (a Google Play license tester the admin allows, 2026-11-21): a type of their own that is not a recharge (no CoinsRecharged),
 * a free mint in the ledger (the app's earnings page sums MINT_PAID: a test is never a sale), out of every report that sums 'charges', named in the coin history
 * in both languages (the title match has no default: a missing line is an UnhandledMatchError on the history page), and that no feature may credit.
 */
final class TestPurchaseCoinTypeTest extends TestCase
{
    public function test_it_is_not_a_recharge_and_not_a_charge_in_the_reports(): void
    {
        $this->assertNull(UserCoinLogType::TEST_PURCHASE->rechargeSource(), 'no CoinsRecharged: no recharge medal, charge event or level counts it');
        $meta = UserCoinLogType::TEST_PURCHASE->meta();
        $this->assertNotSame('charges', $meta['sub_type'], 'the charge reports sum the sub type charges');
        $this->assertSame('test_purchase', $meta['sub_type']);
        $this->assertSame('google_play_test', $meta['item_name']);
        $this->assertNull($meta['queue_job']);
    }

    public function test_the_ledger_counts_it_as_a_free_mint_never_a_sale(): void
    {
        $test = CoinLedgerClasses::classify(UserCoinLogType::TEST_PURCHASE, 500);
        $this->assertSame(CoinLedgerClasses::MINT_FREE, $test['class']);
        $this->assertSame('mint:test', $test['counterparty']);
        $this->assertSame('wallet', $test['feature']);

        // the control: a paid Google purchase is a sale
        $this->assertSame(CoinLedgerClasses::MINT_PAID, CoinLedgerClasses::classify(UserCoinLogType::GOOGLE_PAY, 500)['class']);
    }

    public function test_no_feature_may_credit_it(): void
    {
        $this->assertFalse(CoinCreditReasons::creditable(UserCoinLogType::TEST_PURCHASE));
        // the control: a free type a feature does credit
        $this->assertTrue(CoinCreditReasons::creditable(UserCoinLogType::WEEKLY_CP));
    }

    public function test_the_coin_history_names_it_in_arabic_and_english_with_google_play_in_english(): void
    {
        app()->setLocale('en');
        $this->assertSame('Google Play test purchase', UserCoinLogType::TEST_PURCHASE->title());
        app()->setLocale('ar');
        $ar = UserCoinLogType::TEST_PURCHASE->title();
        $this->assertNotSame('coin_log_type_test_purchase', $ar, 'the key has an Arabic text');
        $this->assertStringContainsString('Google Play', $ar, 'the product name stays in English');
    }
}
