<?php

namespace Modules\Chat\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ChatArabicIsPlainStandardTest extends TestCase
{
    private const SLANG = [
        'اللي', 'اللى', 'دلوقتي', 'دلوقت', 'علشان', 'عشان', 'ابعت', 'ابعتي', 'ابعتلي', 'يبعتلك', 'عايز', 'عايزة', 'عاوز', 'مش',
        'مفيش', 'مافيش', 'ده', 'دي', 'دول', 'كده', 'ازاي', 'إزاي', 'ايه', 'إيه', 'فين', 'مين', 'لسه', 'لسا', 'بتاع', 'بتاعتك',
        'بتاعك', 'رسايل', 'قايمة', 'القايمة', 'إنت', 'عندك', 'معاك', 'تاني', 'كمان', 'برضو', 'بس', 'أوي', 'اوي', 'مينفعش', 'هتتمسح',
        'بتتبعت', 'بتوصلك', 'بتقراها', 'شايف', 'يقدر', 'يشوفه', 'يشوف', 'خلّي', 'خلي', 'ماعدا', 'مايتنزّلش', 'امسح', 'دوّر', 'نزّل',
    ];

    /** @return list<string> */
    private function files(): array
    {
        $files = [];
        foreach (['Chat', 'ChatGroups', 'ChatChannels', 'ChatStories'] as $module) {
            $base = dirname(__DIR__, 3) . '/' . $module . '/Resources';
            foreach ([$base . '/lang/ar.json', $base . '/i18n/app/ar.json'] as $path) {
                if (is_file($path)) {
                    $files[] = $path;
                }
            }
            foreach (glob($base . '/lang/ar/*.php') ?: [] as $path) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /** @return array<string, string> "file::key" => the Arabic text */
    private function texts(): array
    {
        $out = [];
        foreach ($this->files() as $path) {
            $rows = str_ends_with($path, '.json') ? json_decode((string) file_get_contents($path), true) : include $path;
            foreach ($rows as $key => $value) {
                $out[str_replace(dirname(__DIR__, 3) . '/', '', str_replace(chr(92), '/', $path)) . '::' . $key] = (string) $value;
            }
        }

        return $out;
    }

    public function test_the_arabic_texts_are_plain_standard_arabic(): void
    {
        $hits = [];
        foreach ($this->texts() as $where => $text) {
            foreach (preg_split('/[^\p{Arabic}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (in_array($word, self::SLANG, true)) {
                    $hits[] = $where . ' => ' . $word;
                }
            }
        }

        $this->assertSame([], $hits);
    }

    public function test_the_guard_catches_slang(): void
    {
        $words = preg_split('/[^\p{Arabic}]+/u', 'الرسائل اللي بتوصلك مش هنا', -1, PREG_SPLIT_NO_EMPTY);

        $this->assertSame(['اللي', 'بتوصلك', 'مش'], array_values(array_intersect($words, self::SLANG)));
    }
}
