<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/**
 * The Third Party settings page draws the phone (Firebase, Twilio SMS) and Google cards through the 'settings.third_party' slot,
 * each from its own add-on's view; the base page keeps none of them, nor their tab buttons.
 */
final class ThirdPartyLoginCardsTest extends TestCase
{
    private const CARDS = [
        'phone_firebase' => ['login_phone', 'login_phone::settings.phone_firebase', 'firebase_web_api_key'],
        'phone_twilio' => ['login_phone', 'login_phone::settings.phone_twilio', 'twilio_account_sid'],
        'google_login' => ['advanced_login', 'advanced_login::settings.google_login', 'google_client_id'],
    ];

    public function test_each_card_is_registered_by_its_add_on_and_draws_its_own_fields(): void
    {
        foreach (self::CARDS as $key => [, $view, $field]) {
            $card = PanelSlots::get('settings.third_party', $key);
            $this->assertNotNull($card, "{$key} is registered");
            $this->assertSame($view, $card['view']);
            $this->assertStringContainsString('name="' . $field . '"', view($view)->render(), "{$key} draws {$field}");
        }
    }

    public function test_the_base_page_carries_none_of_them(): void
    {
        $blade = (string) file_get_contents(resource_path('views/admin/settings/third_party.blade.php'));

        foreach (['tpLogin', 'tpTwilioSms', 'tpGoogleLogin', 'firebase_web_api_key', 'twilio_account_sid', 'google_client_id', 'Phone Login', 'Google Login'] as $needle) {
            $this->assertStringNotContainsString($needle, $blade, $needle);
        }
        $this->assertStringContainsString('PanelSlots::all(\'settings.third_party\')', $blade);
    }
}
