<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

/** Install and remove of PayPal and Stripe (the round is PaymentGatewaysInstallRemoveCase). */
final class PaymentGatewaysInstallRemovePayPalStripeTest extends PaymentGatewaysInstallRemoveCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function gateways(): array
    {
        return [
            'paypal' => ['payment_paypal', 'PaymentPayPal', 'paypal'],
            'stripe' => ['payment_stripe', 'PaymentStripe', 'strip'],
        ];
    }
}
