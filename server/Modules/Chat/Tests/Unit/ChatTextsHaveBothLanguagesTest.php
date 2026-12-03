<?php

namespace Modules\Chat\Tests\Unit;

use Modules\Chat\Entities\ChatReport;
use PHPUnit\Framework\TestCase;

final class ChatTextsHaveBothLanguagesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    private function json(string $lang): array
    {
        $own = json_decode((string) file_get_contents("{$this->root}/Resources/lang/{$lang}.json"), true, 512, JSON_THROW_ON_ERROR);
        // The words several features share are defined once in the base (resources/lang), which is always installed and read by the module as its own.
        $base = json_decode((string) file_get_contents(dirname($this->root, 2) . "/resources/lang/{$lang}.json"), true, 512, JSON_THROW_ON_ERROR);

        return $own + $base;
    }

    private function usedKeys(): array
    {
        $keys = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(chr(92), '/', (string) $file);
            if (!preg_match('/\.php$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                continue;
            }
            if (preg_match_all('/(?<![A-Za-z_>:])__\(\s*([\'"])((?:(?!\1).)+)\1/', (string) file_get_contents($path), $m)) {
                foreach ($m[2] as $key) {
                    if (!str_contains($key, '::') && !preg_match('/^[a-z_]+\.[a-z_.]+$/', $key)) {
                        $keys[$key] = $path;
                    }
                }
            }
        }

        return $keys;
    }

    public function test_every_key_used_in_code_has_an_arabic_and_an_english_value(): void
    {
        foreach (['ar', 'en'] as $lang) {
            $file = $this->json($lang);
            $missing = array_keys(array_filter($this->usedKeys(), static fn ($path, $key) => !isset($file[$key]) || trim((string) $file[$key]) === '', ARRAY_FILTER_USE_BOTH));
            $this->assertSame([], $missing, "keys without a {$lang} value");
        }
    }

    public function test_the_words_the_panel_builds_from_data_are_translated_too(): void
    {
        $words = [];
        foreach (array_merge(ChatReport::REASONS, ChatReport::TARGET_TYPES) as $w) {
            $words[] = ucfirst(str_replace('_', ' ', $w));
        }
        foreach (['friends', 'guest', 'group'] as $roomType) {
            $words[] = ucfirst($roomType);
        }
        foreach (['ar', 'en'] as $lang) {
            $file = $this->json($lang);
            $this->assertSame([], array_values(array_filter($words, static fn ($w) => !isset($file[$w]))), "words without a {$lang} value");
        }
    }

    public function test_the_two_language_files_carry_the_same_keys(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys($this->json('en')), array_keys($this->json('ar')))));
        $this->assertSame([], array_values(array_diff(array_keys($this->json('ar')), array_keys($this->json('en')))));
    }
}
