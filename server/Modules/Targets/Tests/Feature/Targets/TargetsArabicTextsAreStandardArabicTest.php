<?php

namespace Modules\Targets\Tests\Feature\Targets;

use PHPUnit\Framework\TestCase;

/**
 * The Arabic texts of the panel and the app are in simple standard Arabic. Up to 1.4.11 many messages of the unit system were written in
 * Egyptian dialect ("دلوقتي", "مفيش", "اللي", "عشان", ...). No Arabic text of the add-on holds a word from the list below.
 */
class TargetsArabicTextsAreStandardArabicTest extends TestCase
{
    /** dialect words, without diacritics; none of them is a word of standard Arabic */
    private const DIALECT = [
        'دلوقتي', 'مفيش', 'ينفعش', 'عشان', 'علشان', 'اللي', 'إمتى', 'امتى', 'كام', 'أيوه', 'أيوة', 'بالظبط', 'خلاص', 'بتاع', 'بتاعة',
        'شغال', 'شغالة', 'الشغال', 'ده', 'دي', 'دول', 'لسه', 'بس', 'مش', 'كده', 'إزاي', 'ازاي', 'عايز', 'اتحفظ', 'اتحفظت', 'اتستبدلت',
        'ماتحولش', 'هياخدوا', 'هيقفل', 'هيتحسب', 'هتتقرب', 'يشيله', 'بيروح',
    ];

    public function test_no_arabic_text_of_the_add_on_is_in_dialect(): void
    {
        $resources = dirname(__DIR__, 3) . '/Resources';
        $files = array_merge(
            [$resources . '/lang/ar.json', $resources . '/i18n/app/ar.json'],
            glob($resources . '/lang/ar/*.php') ?: [],
        );

        $found = [];
        foreach ($files as $file) {
            $this->assertFileExists($file);
            foreach ($this->texts($file) as $key => $text) {
                $words = preg_split('/[^\p{L}]+/u', (string) preg_replace('/\p{Mn}/u', '', $text), -1, PREG_SPLIT_NO_EMPTY);
                $dialect = array_values(array_intersect($words, self::DIALECT));
                if ($dialect !== []) {
                    $found[] = substr($file, strlen($resources) + 1) . ' ' . $key . ': ' . implode(', ', $dialect);
                }
            }
        }

        $this->assertSame([], $found, 'Arabic texts in dialect');
    }

    /** @return array<string, string> every text of a language file, by its key (nested keys joined by dots) */
    private function texts(string $file): array
    {
        $data = str_ends_with($file, '.json') ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : require $file;
        $out = [];
        $walk = function (array $node, string $prefix) use (&$walk, &$out): void {
            foreach ($node as $key => $value) {
                if (is_array($value)) {
                    $walk($value, $prefix . $key . '.');
                } else {
                    $out[$prefix . $key] = (string) $value;
                }
            }
        };
        $walk($data, '');

        return $out;
    }
}
