<?php

namespace Modules\PaymentGateways\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hamza and ta marbuta misspellings the Arabic texts of payment_gateways had (ar.json and ar/*.php) and must not get back:
 * "اضافة" for "إضافة", "اعدادات" for "إعدادات", "الى" for "إلى", a feminine noun ending written with "ه" instead of "ة" ...
 * A pronoun ending ("ه" = him/it) is correct and is not in the list: only the words that were wrong are.
 */
class ArabicTextsSpellingTest extends TestCase
{
    private const WRONG = [
        'اضافة' => 'إضافة',
        'اعدادات' => 'إعدادات',
        'اعددات' => 'إعدادات',
        'اجمالي' => 'إجمالي',
        'الاعضاء' => 'الأعضاء',
        'ايقاف' => 'إيقاف',
        'الى' => 'إلى',
        'اليه' => 'إليه',
        'مشكله' => 'مشكلة',
        'مره' => 'مرة',
        'اخرى' => 'أخرى',
        'ادخل' => 'أدخل',
        'الغاء' => 'إلغاء',
        'اعادة' => 'إعادة',
        'الاموال' => 'الأموال',
        'الاولي' => 'الأولى',
        'الاداره' => 'الإدارة',
        'متاكد' => 'متأكد',
        'انجليزي' => 'الإنجليزية',
        'القيمه' => 'القيمة',
        'وكاله' => 'وكالة',
        'الوكاله' => 'الوكالة',
        'المحفظه' => 'المحفظة',
        'محفظه' => 'محفظة',
        'طريقه' => 'طريقة',
        'المستخدين' => 'المستخدمين',
        'شحننات' => 'شحنات',
        'االمستلم' => 'المستلم',
        'وكلات' => 'وكالات',
        'الموثقين' => 'الموثّقين',
        'تغير' => 'تغيير',
        'اكسل' => 'Excel',
    ];

    /** @return list<string> */
    private function files(): array
    {
        $lang = dirname(__DIR__, 2) . '/Resources/lang';
        $files = array_merge(glob($lang . '/ar/*.php') ?: [], [$lang . '/ar.json']);
        $this->assertGreaterThan(1, count($files));

        return $files;
    }

    private function has(string $word, string $text): bool
    {
        return 1 === preg_match('/(?<![\x{0621}-\x{064A}])' . preg_quote($word, '/') . '(?![\x{0621}-\x{064A}])/u', $text);
    }

    public function test_no_arabic_text_of_the_module_carries_a_known_misspelling(): void
    {
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            foreach (self::WRONG as $wrong => $right) {
                $this->assertFalse($this->has($wrong, $source), basename($file) . ": \"{$wrong}\" is a misspelling of \"{$right}\"");
            }
        }
    }

    public function test_the_guard_catches_a_misspelling_and_leaves_the_right_spelling(): void
    {
        $this->assertTrue($this->has('اضافة', '"Add": "اضافة الشحن"'));
        $this->assertFalse($this->has('اضافة', '"Add": "إضافة الشحن"'));
        $this->assertFalse($this->has('تغير', '"x": "تغيير"'));
    }
}
