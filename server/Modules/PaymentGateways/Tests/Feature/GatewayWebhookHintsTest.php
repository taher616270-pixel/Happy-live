<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Tests\TestCase;

/**
 * The address box of each gateway on its edit form (webhook or IPN URL) carries a hint that tells the admin where to paste it in the gateway's own
 * dashboard. The hint is a translated text of the add-on (read from its lang files, so the test needs no installed feature), in English and in Arabic, and the view passes it to the kit's copy-field.
 */
class GatewayWebhookHintsTest extends TestCase
{
    private const GATEWAYS = [
        'PaymentStripe' => ['paymentstripe', 'stripe', 'webhook_hint', 'Stripe'],
        'PaymentPayPal' => ['paymentpaypal', 'paypal', 'webhook_hint', 'PayPal'],
        'PaymentCashFree' => ['paymentcashfree', 'cash_free', 'webhook_hint', 'Cashfree'],
        'PaymentOpay' => ['paymentopay', 'opay', 'webhook_hint', 'OPay'],
        'PaymentCodapay' => ['paymentcodapay', 'codapay', 'webhook_hint', 'Codapay'],
        'PaymentNowPayments' => ['paymentnowpayments', 'nowpayments', 'ipn_hint', 'NOWPayments'],
    ];

    public function test_every_gateway_hint_is_translated_and_names_the_gateway_panel_and_the_view_uses_it(): void
    {
        foreach (self::GATEWAYS as $module => [$ns, $view, $key, $panel]) {
            foreach (['en', 'ar'] as $locale) {
                $text = (require base_path("Modules/{$module}/Resources/lang/{$locale}/admin.php"))[$key] ?? '';
                $this->assertNotSame('', $text, "{$module} {$locale}: the hint is missing");
                $this->assertStringContainsString($panel, $text, "{$module} {$locale}: the hint names the gateway's own panel");
            }

            $blade = file_get_contents(base_path("Modules/{$module}/Resources/views/gateway_form/{$view}.blade.php"));
            // the hint is the translation itself, or the translation through IsolatedText (English names isolated in a right-to-left page)
            $this->assertMatchesRegularExpression("/<x-panel\\.copy-field[^>]*:hint=\"(?:\\\\Modules\\\\PaymentGateways\\\\Support\\\\IsolatedText::of\\()?__\\('{$ns}::admin\\.{$key}'\\)\\)?\"/", $blade, "{$module}: the copy-field passes the hint");
        }
    }
}
