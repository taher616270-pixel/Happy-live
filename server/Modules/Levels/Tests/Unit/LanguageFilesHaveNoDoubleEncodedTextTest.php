<?php

namespace Modules\Levels\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Twenty Arabic texts of the panel dictionary were saved as UTF-8 that had been read as Latin-1 and written as UTF-8 again ("Ø§ÙØ®Ø¨Ø±Ø©" for "الخبرة"), so the
 * panel showed letters nobody reads and the file the buyer receives carried them. This reads every language and text file the levels and levels_charge
 * features ship - the panel dictionaries, the server texts the app imports, the feature description, the market listing - and fails on a key or a text that is
 * such a double encoding. It also builds the broken shape itself, from good Arabic, so the check is proved to catch what happened.
 */
class LanguageFilesHaveNoDoubleEncodedTextTest extends TestCase
{
    private const MODULES = ['Levels', 'LevelsCharge'];

    /** UTF-8 that was read as a one-byte charset and written as UTF-8 again: every char is one byte of the real text, and those bytes are the UTF-8 of something else. */
    public static function isDoubleEncoded(string $text): bool
    {
        if (preg_match('/[^\x00-\x7F]/u', $text) !== 1) {
            return false;
        }
        foreach (['ISO-8859-1', 'Windows-1252'] as $charset) {
            $bytes = mb_convert_encoding($text, $charset, 'UTF-8');
            // a char the charset has no byte for came back as "?": the text is not in this charset
            if (mb_convert_encoding($bytes, 'UTF-8', $charset) === $text && $bytes !== $text && preg_match('/[\x80-\xFF]/', $bytes) === 1 && mb_check_encoding($bytes, 'UTF-8')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the places (file and key path) of every key or text that is double encoded */
    private function findIn(string $path, mixed $node, string $at = ''): array
    {
        $found = [];
        if (is_array($node)) {
            foreach ($node as $key => $value) {
                if (is_string($key) && self::isDoubleEncoded($key)) {
                    $found[] = "{$path}: the key \"{$key}\"";
                }
                array_push($found, ...$this->findIn($path, $value, $at . '/' . $key));
            }
        } elseif (is_string($node) && self::isDoubleEncoded($node)) {
            $found[] = "{$path}: {$at}";
        }

        return $found;
    }

    /** @return list<string> */
    private function scan(string $dir): array
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $name = str_replace('\\', '/', $file->getPathname());
            $inTexts = str_contains($name, '/Resources/lang/') || str_contains($name, '/Resources/i18n/') || str_ends_with($name, '/Resources/lang-moves.json')
                || str_ends_with($name, '/market/listing.json') || str_ends_with($name, '/feature.json');
            if (! $inTexts) {
                continue;
            }
            $extension = strtolower($file->getExtension());
            if ($extension === 'json') {
                $data = json_decode((string) file_get_contents($name), true);
                $found = array_merge($found, is_array($data) ? $this->findIn($name, $data) : ["{$name}: is not valid JSON"]);
            } elseif ($extension === 'php') {
                $data = include $name;
                $found = array_merge($found, is_array($data) ? $this->findIn($name, $data) : []);
            }
        }

        return $found;
    }

    public function test_no_language_or_text_file_of_the_levels_features_holds_a_double_encoded_text(): void
    {
        $found = [];
        foreach (self::MODULES as $module) {
            $dir = dirname(__DIR__, 3) . '/' . $module;
            $this->assertDirectoryExists($dir);
            $found = array_merge($found, $this->scan($dir));
        }

        $this->assertSame([], $found, "these texts were saved as UTF-8 read as Latin-1 and encoded again; write the Arabic itself:\n" . implode("\n", $found));
    }

    public function test_the_check_catches_good_arabic_written_the_wrong_way_and_leaves_real_text_alone(): void
    {
        foreach (['الخبرة', 'اتضافت :amount خبرة', 'مستوى الثراء {level}', 'مصادر الـXP', 'إعادة الحساب خلصت'] as $arabic) {
            $broken = mb_convert_encoding($arabic, 'UTF-8', 'ISO-8859-1');
            $this->assertNotSame($arabic, $broken);
            $this->assertTrue(self::isDoubleEncoded($broken), "the broken shape of \"{$arabic}\" is caught");
            $this->assertFalse(self::isDoubleEncoded($arabic), "\"{$arabic}\" is real text");
        }
        $this->assertTrue(self::isDoubleEncoded("\u{00C3}\u{00A9}"), 'e-acute read as Latin-1');
        $this->assertTrue(self::isDoubleEncoded("\u{00E2}\u{20AC}\u{2122}"), 'a right quote read as Windows-1252');
        foreach (['Café', 'Ça va', 'Größe', 'Tema seç» listesi', 'Panelin «Tema seç»', 'LV 5', '', 'plain ascii', 'ملف'] as $real) {
            $this->assertFalse(self::isDoubleEncoded($real), "\"{$real}\" is real text");
        }
    }

    public function test_the_scan_names_the_file_and_the_key_of_a_broken_dictionary(): void
    {
        $dir = sys_get_temp_dir() . '/levels-lang-scan-' . bin2hex(random_bytes(6));
        mkdir($dir . '/Resources/lang', 0777, true);
        $broken = mb_convert_encoding('الخبرة', 'UTF-8', 'ISO-8859-1');
        file_put_contents($dir . '/Resources/lang/ar.json', json_encode(['XP' => $broken, 'Fine' => 'سليم', $broken => 'key'], JSON_UNESCAPED_UNICODE));

        try {
            $found = $this->scan($dir);
        } finally {
            unlink($dir . '/Resources/lang/ar.json');
            rmdir($dir . '/Resources/lang');
            rmdir($dir . '/Resources');
            rmdir($dir);
        }

        $this->assertCount(2, $found);
        $this->assertStringContainsString('ar.json: /XP', $found[0]);
        $this->assertStringContainsString('the key', $found[1]);
    }
}
