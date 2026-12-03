<?php

namespace Modules\Levels\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The levels pages showed "Wealth level 3" and "Next Level Experience:" in the wrong words because a title was built from two texts and a number joined
 * with `+`, and the tab and card names were keys other features also own. Every text of the levels and levels_charge strings files is an English key and
 * needs its Arabic in the file its feature ships; a text that carries `{level}` or `{exp}` carries it in the Arabic too; no Arabic ends in a colon or a space;
 * and the keys of the two features are their own (no other feature's file holds the same key, so a change here changes nothing there). Reads the app
 * checkout named by APP_REPO_PATH (or the app next to the backend) and skips when there is none.
 */
class LevelsAppStringsHaveArabicTest extends TestCase
{
    private const FEATURES = ['levels' => 'Levels', 'levels_charge' => 'LevelsCharge'];

    /** keys the feature shares on purpose with other features' texts, and that stay in the file for them */
    private const SHARED = ['Level', 'Grade', 'no available levels', "We couldn't find any levels. Please try again later.", 'Level icons'];

    private function appRoot(): ?string
    {
        foreach ([getenv('APP_REPO_PATH') ?: null, dirname(__DIR__, 5) . '/app', dirname(__DIR__, 6) . '/app'] as $root) {
            if ($root !== null && is_dir($root . '/lib/src/features/levels')) {
                return $root;
            }
        }

        return null;
    }

    /** @return array<string, string> "file:constant" => the English text */
    private function keys(string $dir): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.dart') || ! str_contains(strtolower($file->getFilename()), 'strings')) {
                continue;
            }
            preg_match_all('/static const String (\w+)\s*=\s*((?:\s*(?:"[^"\n]*"|\'[^\'\n]*\'))+)\s*;/', (string) file_get_contents($file->getPathname()), $found, PREG_SET_ORDER);
            foreach ($found as $one) {
                preg_match_all('/"([^"\n]*)"|\'([^\'\n]*)\'/', $one[2], $parts, PREG_SET_ORDER);
                $text = '';
                foreach ($parts as $part) {
                    $text .= $part[1] !== '' ? $part[1] : ($part[2] ?? '');
                }
                $out[$file->getFilename() . ':' . $one[1]] = stripcslashes($text);
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function arabic(string $module): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . "/{$module}/Resources/i18n/app/ar.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_text_has_its_arabic_with_its_numbers_and_no_stray_colon_or_space(): void
    {
        $root = $this->appRoot();
        if ($root === null) {
            $this->markTestSkipped('no app checkout next to the backend (set APP_REPO_PATH)');
        }

        foreach (self::FEATURES as $feature => $module) {
            $keys = $this->keys($root . '/lib/src/features/' . $feature);
            $ar = $this->arabic($module);
            $this->assertGreaterThanOrEqual(4, count($keys), "the {$feature} strings were read");

            $missing = array_keys(array_filter($keys, fn (string $text): bool => ! array_key_exists($text, $ar)));
            $this->assertSame([], $missing, "these {$feature} texts have no Arabic in Modules/{$module}/Resources/i18n/app/ar.json");

            foreach ($keys as $where => $text) {
                foreach (['level', 'exp'] as $name) {
                    if (str_contains($text, '{' . $name . '}')) {
                        $this->assertStringContainsString('{' . $name . '}', $ar[$text], "{$where}: the Arabic keeps the {{$name}} the English carries");
                    }
                }
                $this->assertSame(trim($ar[$text], " :\t"), $ar[$text], "{$where}: the Arabic has no colon or space at its end");
            }
            foreach ($ar as $english => $arabic) {
                $this->assertSame(trim($arabic, " :\t"), $arabic, "{$english}: the Arabic has no colon or space at its end");
            }
        }
    }

    public function test_the_texts_of_the_tabs_and_cards_are_the_features_own_and_wealth_is_one_word(): void
    {
        $root = $this->appRoot();
        if ($root === null) {
            $this->markTestSkipped('no app checkout next to the backend (set APP_REPO_PATH)');
        }
        $own = [];
        foreach (self::FEATURES as $feature => $module) {
            $own += array_diff($this->keys($root . '/lib/src/features/' . $feature), self::SHARED);
        }
        $this->assertContains('Wealth level {level}', $own);

        $others = [];
        foreach (glob(dirname(__DIR__, 4) . '/Modules/*/Resources/i18n/app/ar.json') ?: [] as $file) {
            $module = basename(dirname($file, 4));
            if (! in_array($module, self::FEATURES, true)) {
                $others[$module] = array_keys(json_decode((string) file_get_contents($file), true) ?: []);
            }
        }
        foreach ($own as $where => $text) {
            foreach ($others as $module => $keys) {
                $this->assertNotContains($text, $keys, "{$where}: \"{$text}\" is also a key of {$module}");
            }
        }

        $ar = $this->arabic('Levels');
        $this->assertSame('الثراء', $ar['Wealth level']);
        $this->assertSame('مستوى الثراء {level}', $ar['Wealth level {level}']);
        $this->assertStringNotContainsString('ثروة', (string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json') . file_get_contents(dirname(__DIR__, 2) . '/Resources/lang/ar.json'));
        $this->assertSame('الشحن', $this->arabic('LevelsCharge')['Charge level']);
    }
}
