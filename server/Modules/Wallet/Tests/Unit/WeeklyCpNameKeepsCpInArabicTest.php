<?php

namespace Modules\Wallet\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** CP is the product's name and is never translated: the Arabic coin-history type keeps «CP» and never says «ثنائي». */
class WeeklyCpNameKeepsCpInArabicTest extends TestCase
{
    public function test_the_arabic_weekly_cp_type_keeps_cp(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('CP', $ar['coin_log_type_weekly_cp']);
        $this->assertStringNotContainsString('ثنائي', json_encode($ar, JSON_UNESCAPED_UNICODE));
    }
}
