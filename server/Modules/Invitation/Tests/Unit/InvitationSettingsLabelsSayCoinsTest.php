<?php

namespace Modules\Invitation\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The product's one word for the currency is «كوينز». The money labels of the settings page said «عملات».
 *
 * @group i18n
 */
class InvitationSettingsLabelsSayCoinsTest extends TestCase
{
    public function test_the_money_labels_say_koinz_not_omlat(): void
    {
        $texts = require dirname(__DIR__, 2) . '/Resources/lang/ar/invitation.php';

        $this->assertSame('حد السحب (كوينز)', $texts['withdrawal_limit']);

        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/feature.json'), true);
        foreach ($manifest['slots']['notification_types'] as $event) {
            $this->assertStringContainsString('{coins} كوينز', $event['texts']['ar']['body'], $event['key']);
        }
        $this->assertSame('كوينز في كل عملية.', json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true)['coins per request.']);

        foreach ($texts as $key => $text) {
            $this->assertStringNotContainsString('عملات', (string) $text, "{$key} calls the coins «عملات»");
            $this->assertStringNotContainsString('عملة', (string) $text, "{$key} calls the coins «عملة»");
        }
    }

    public function test_the_app_bundle_says_koinz_too(): void
    {
        $app = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true);

        $this->assertSame('الكوينز المشحونة', $app['Coins charged']);
        $this->assertSame('استخراج الكوينز', $app['Extract Coins']);
        $this->assertStringContainsString('كوينز', $app['When a friend you invited charges coins, your commission appears here.']);

        foreach ($app as $key => $text) {
            $this->assertStringNotContainsString('عملات', (string) $text, "app text «{$key}» calls the coins «عملات»");
            $this->assertStringNotContainsString('العملات', (string) $text, "app text «{$key}» calls the coins «العملات»");
            $this->assertStringNotContainsString('عملة', (string) $text, "app text «{$key}» calls the coins «عملة»");
        }
    }
}
