<?php

namespace Modules\Gifts\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A text key is an English text and the Arabic lives in ar.json: no page or class of the gifts and lucky gifts feeds __() an Arabic sentence as its
 * key (the settings pages did, and a key that is a translation can not be told apart from a missing one).
 */
class GiftsTextKeysAreEnglishTest extends TestCase
{
    public function test_no_text_key_of_the_gifts_modules_is_arabic(): void
    {
        $hits = [];
        foreach (['Gifts', 'LuckyGifts'] as $module) {
            $root = dirname(__DIR__, 3) . '/' . $module;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/')) {
                    continue;
                }
                if (preg_match_all('/__\(\s*([\'"])((?:(?!\1).)*[\x{0600}-\x{06FF}](?:(?!\1).)*)\1/u', (string) file_get_contents($path), $m)) {
                    foreach ($m[2] as $key) {
                        $hits[] = $path . ' : ' . $key;
                    }
                }
            }
        }

        $this->assertSame([], $hits, implode("\n", $hits));
    }
}
