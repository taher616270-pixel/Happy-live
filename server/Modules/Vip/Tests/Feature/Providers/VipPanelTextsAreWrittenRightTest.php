<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Providers;

use Tests\TestCase;

/** The VIP's panel words that the audit of 2026-11-08 found misspelt: the gift page's name and the "active for VIP" switch. */
final class VipPanelTextsAreWrittenRightTest extends TestCase
{
    public function test_the_arabic_gift_title_and_the_active_for_vip_switch_are_spelt_right(): void
    {
        $this->app->setLocale('ar');
        $file = (array) json_decode((string) file_get_contents(base_path('Modules/Vip/Resources/lang/ar.json')), true);

        foreach (['vips dedicate', 'Gift VIP', 'vips_dedicate'] as $key) {
            $this->assertSame('إهداء VIP', $file[$key], $key);
        }
        $this->assertSame('تفعيل VIP', $file['active_for_vip']);
        $this->assertSame('تفعيل VIP', $file['vip product active for vip'], 'the key the product form uses: the base words active_for_vip in lower case');
        $this->assertSame('للشراء بعضوية VIP (أقل مستوى)', $file['buy with vip'], 'the same words as the store');
    }
}
