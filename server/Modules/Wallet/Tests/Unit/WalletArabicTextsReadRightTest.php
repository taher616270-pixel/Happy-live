<?php

namespace Modules\Wallet\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Arabic texts that read wrong in the wallet's panel: a leading space, «أيد» for validate, «معامل» for the request data. */
class WalletArabicTextsReadRightTest extends TestCase
{
    public function test_the_four_texts_read_right(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('الشحنات', $ar['charge system']);
        $this->assertSame('الدولار', $ar['dollar']);
        $this->assertSame('تأكيد', $ar['validate']);
        $this->assertSame('بيانات الطلب ناقصة', $ar['missing param']);
    }

    public function test_no_arabic_text_starts_or_ends_with_a_space(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        foreach ($ar as $key => $text) {
            if (is_string($text)) {
                $this->assertSame(trim($text), $text, "the text of '{$key}' has a space at an end");
            }
        }
    }
}
