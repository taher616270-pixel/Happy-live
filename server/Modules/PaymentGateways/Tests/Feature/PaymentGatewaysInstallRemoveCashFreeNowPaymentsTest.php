<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

/** Install and remove of CashFree and NowPayments (the round is PaymentGatewaysInstallRemoveCase). */
final class PaymentGatewaysInstallRemoveCashFreeNowPaymentsTest extends PaymentGatewaysInstallRemoveCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function gateways(): array
    {
        return [
            'cashfree' => ['payment_cashfree', 'PaymentCashFree', 'cash_free'],
            'nowpayments' => ['payment_nowpayments', 'PaymentNowPayments', 'nowpayments'],
        ];
    }
}
