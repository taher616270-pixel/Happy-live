<?php

namespace Tests\Unit;

use App\Support\ArabicText;
use PHPUnit\Framework\TestCase;

class ArabicTextTest extends TestCase
{
    /** @dataProvider cases */
    public function test_one_spelling(string $typed, string $expected): void
    {
        $this->assertSame($expected, ArabicText::normalize($typed));
    }

    public static function cases(): array
    {
        return [
            'hamza above' => ['أحمد', 'احمد'],
            'hamza below' => ['إحمد', 'احمد'],
            'madda' => ['آمنة', 'امنه'],
            'waw hamza' => ['مؤمن', 'مومن'],
            'ya hamza' => ['عائشة', 'عايشه'],
            'ta marbuta' => ['فاطمة', 'فاطمه'],
            'alef maqsura' => ['مصطفى', 'مصطفي'],
            'marks' => ['أَحْمَد', 'احمد'],
            'tatweel' => ['احـمـد', 'احمد'],
            'latin case' => ['AhMeD', 'ahmed'],
            'spaces' => ["  محمد \t علي ", 'محمد علي'],
            'shadda' => ['محمّد', 'محمد'],
            'empty' => ['', ''],
        ];
    }

    public function test_a_non_scalar_is_nothing(): void
    {
        $this->assertSame('', ArabicText::normalize(['x']));
        $this->assertSame('', ArabicText::normalize(null));
    }
}
