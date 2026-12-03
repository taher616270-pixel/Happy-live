<?php

namespace Modules\PaymentGateways\Tests\Unit;

use App\Support\Secrets\SecretInventory;
use Tests\TestCase;

/**
 * `secrets:encrypt --apply` refuses a server while a module that keeps a secret does not declare it in `slots.data.secrets` of its feature.json
 * (the vault would leave the key in the clear). The seven gateway add-ons name the secret settings they read, so the vault encrypts them.
 */
class GatewaySecretsAreDeclaredTest extends TestCase
{
    private const GATEWAYS = [
        'PaymentCashFree' => ['cashfree_secret_key'],
        'PaymentCodapay' => ['codapay_api_key'],
        'PaymentGooglePlay' => ['google_pay_service_account'],
        'PaymentNowPayments' => ['nowpayments_api_key', 'nowpayments_ipn_secret'],
        'PaymentOpay' => ['opay_secret_key'],
        'PaymentPayPal' => ['paypal_client_secret'],
        'PaymentStripe' => ['stripe_secret_key', 'stripe_test_secret_key', 'stripe_webhook_secret'],
    ];

    public function test_no_gateway_is_listed_as_undeclared_by_the_vault_dry_run(): void
    {
        $missing = array_intersect_key(SecretInventory::undeclared(), self::GATEWAYS);

        $this->assertSame([], $missing, 'a gateway keeps a secret its feature.json does not declare');
    }

    public function test_each_gateway_declares_the_secrets_the_inventory_names(): void
    {
        foreach (self::GATEWAYS as $module => $keys) {
            $declared = SecretInventory::declaredBy(base_path("Modules/{$module}/feature.json"));

            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $declared, "{$module} does not declare {$key}");
            }
        }
    }
}
