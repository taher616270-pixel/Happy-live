<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Misspellings the base's Arabic texts had and must not get back: "خطئ" for "خطأ" (the app showed it in the validation error), and
 * a feminine noun ending written with "ه" instead of "ة" (الرساله, بالنسبه ...). A pronoun ending ("ه" = him/it: منه، فيه، نفسه) is correct
 * and is not in the list: only the words that were wrong are.
 */
final class ArabicBaseTextsSpellingTest extends TestCase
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
        'ايام' => 'أيام',
        'احصائيات' => 'إحصائيات',
        'اعدادات' => 'إعدادات',
        'الاذونات' => 'الأذونات',
        'والاذونات' => 'والأذونات',
        'الاكواد' => 'الأكواد',
        'اخري' => 'أخرى',
        'اخر' => 'آخر',
    ];

    /** @return list<string> */
    private function files(): array
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            glob($root . '/resources/lang/ar/*.php') ?: [],
            glob($root . '/resources/lang/ar.json') ?: [],
            glob($root . '/database/i18n/app/ar.json') ?: [],
        );
        $this->assertNotEmpty($files);

        return $files;
    }

    public function test_no_arabic_text_of_the_base_carries_a_known_misspelling(): void
    {
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            foreach (self::WRONG as $wrong => $right) {
                $this->assertSame(
                    0,
                    preg_match('/(?<![\x{0621}-\x{064A}])' . preg_quote($wrong, '/') . '(?![\x{0621}-\x{064A}])/u', $source),
                    basename($file) . ": \"{$wrong}\" is a misspelling of \"{$right}\"",
                );
            }
        }
    }

    public function test_the_guard_catches_a_misspelling(): void
    {
        $this->assertSame(1, preg_match('/(?<![\x{0621}-\x{064A}])' . preg_quote('الرساله', '/') . '(?![\x{0621}-\x{064A}])/u', '"Message": "الرساله"'));
        $this->assertSame(0, preg_match('/(?<![\x{0621}-\x{064A}])' . preg_quote('الرساله', '/') . '(?![\x{0621}-\x{064A}])/u', '"Message": "الرسالة"'));
    }
}
