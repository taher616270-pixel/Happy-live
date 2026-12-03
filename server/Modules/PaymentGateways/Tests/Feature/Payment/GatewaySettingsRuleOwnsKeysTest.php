<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Modules\PaymentGateways\Support\GatewaySettingsRule;
use Modules\PaymentGateways\Support\GatewaySecrets;
use App\Support\SettingsGuard;
use Tests\TestCase;

/** Which settings keys belong to the gateways page alone, so every generic settings saver can strip them */
final class GatewaySettingsRuleOwnsKeysTest extends TestCase
{
    public function test_every_gateway_secret_and_every_gateway_switch_is_owned(): void
    {
        $rule = new GatewaySettingsRule();

        foreach (['stripe_secret_key', 'stripe_webhook_secret', 'paypal_client_secret', 'cashfree_secret_key', 'opay_secret_key', 'codapay_api_key', 'nowpayments_api_key', 'nowpayments_ipn_secret'] as $secret) {
            $this->assertTrue($rule->ownsKey($secret), $secret);
        }

        foreach (array_keys(GatewaySecrets::required()) as $type) {
            $this->assertTrue($rule->ownsKey("is_{$type}_active"), "is_{$type}_active");
        }
    }

    public function test_the_spelling_of_the_key_does_not_hide_it(): void
    {
        $rule = new GatewaySettingsRule();

        $this->assertTrue($rule->ownsKey('  Stripe_Secret_Key '));
        $this->assertTrue($rule->ownsKey('IS_STRIP_ACTIVE'));
    }

    public function test_ordinary_settings_are_not_owned(): void
    {
        $rule = new GatewaySettingsRule();

        foreach (['app_title_en', 'hours', 'days', 'agency_target_system', 'is_strip_active_note'] as $key) {
            $this->assertFalse($rule->ownsKey($key), $key);
        }
    }

    public function test_the_registered_guard_strips_them_from_a_generic_payload_and_keeps_the_rest(): void
    {
        $payload = ['hours' => 10, 'stripe_secret_key' => 'x', 'is_strip_active' => '1', 'paypal_client_secret' => 'y'];

        $kept = SettingsGuard::withoutOwnedKeys($payload, $stripped);

        $this->assertSame(['hours' => 10], $kept);
        $this->assertEqualsCanonicalizing(['stripe_secret_key', 'is_strip_active', 'paypal_client_secret'], $stripped);
    }
}
