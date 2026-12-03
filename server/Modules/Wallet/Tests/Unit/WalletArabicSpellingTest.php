<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Misspellings the wallet's Arabic texts had and must not get back: a bare alef where the word takes a hamza (اجمالي, اعدادات, ايقاف),
 * a feminine noun ending written with "ه" instead of "ة" (المحفظه, القيمه), and plain typos. A pronoun ending ("ه" = him/it) is correct
 * and is not in the list: only the words that were wrong are.
 */
final class WalletArabicSpellingTest extends TestCase
{
    private const WRONG = [
        'خطئ' => 'خطأ',
        'الرساله' => 'الرسالة',
        'المحذوفه' => 'المحذوفة',
        'بالنسبه' => 'بالنسبة',
        'المئويه' => 'المئوية',
        'الشبكه' => 'الشبكة',
        'لمده' => 'لمدة',
        'ساعه' => 'ساعة',
        'الصفحه' => 'الصفحة',
        'القائمه' => 'القائمة',
        'الاحداث' => 'الأحداث',
        'احصائيات' => 'إحصائيات',
        'اعدادات' => 'إعدادات',
        'الاذونات' => 'الأذونات',
        'والاذونات' => 'والأذونات',
        'الاكواد' => 'الأكواد',
        'اخري' => 'أخرى',
        'اخر' => 'آخر',
        'االمستلم' => 'المستلم',
        'اجمالي' => 'إجمالي',
        'اجمال' => 'إجمالي',
        'الاكثر' => 'الأكثر',
        'شحنا' => 'شحنًا',
        'الاجراءات' => 'الإجراءات',
        'انفاق' => 'إنفاق',
        'المضفين' => 'المضيفين',
        'القيمه' => 'القيمة',
        'الايام' => 'الأيام',
        'المحفظه' => 'المحفظة',
        'حفله' => 'حفلة',
        'ايقاف' => 'إيقاف',
        'الاساسي' => 'الأساسي',
        'ماسه' => 'ماسة',
        'بوبات' => 'بوابات',
    ];

    private const LETTER = '[\x{0621}-\x{064A}]';

    private function hits(string $wrong, string $source): int
    {
        return (int) preg_match('/(?<!' . self::LETTER . ')' . preg_quote($wrong, '/') . '(?!' . self::LETTER . ')/u', $source);
    }

    public function test_no_arabic_text_of_the_wallet_carries_a_known_misspelling(): void
    {
        $file = dirname(__DIR__, 2) . '/Resources/lang/ar.json';
        $this->assertFileExists($file);
        $texts = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $source = implode(PHP_EOL, array_values($texts));
        foreach (self::WRONG as $wrong => $right) {
            $this->assertSame(0, $this->hits($wrong, $source), "ar.json: \"{$wrong}\" is a misspelling of \"{$right}\"");
        }
    }

    public function test_the_guard_catches_a_misspelling(): void
    {
        $this->assertSame(1, $this->hits('اجمالي', '"total_balance": "اجمالي التارجت"'));
        $this->assertSame(0, $this->hits('اجمالي', '"total_balance": "إجمالي التارجت"'));
    }
}
