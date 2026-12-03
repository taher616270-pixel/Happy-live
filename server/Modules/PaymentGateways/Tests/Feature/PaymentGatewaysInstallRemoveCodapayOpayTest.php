<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

/** Install and remove of Codapay and OPay (the round is PaymentGatewaysInstallRemoveCase). */
final class PaymentGatewaysInstallRemoveCodapayOpayTest extends PaymentGatewaysInstallRemoveCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function gateways(): array
    {
        return [
            'codapay' => ['payment_codapay', 'PaymentCodapay', 'codapay'],
            'opay' => ['payment_opay', 'PaymentOpay', 'opay'],
        ];
    }
}
