<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature;

use Tests\TestCase;

/**
 * The text sync of an update takes a translation only under an English key: a key written in Arabic (or any script but Latin) is refused
 * as key_not_english, so its Arabic is never stored and the screen falls back to the default language. Every key of this feature's text
 * files is English, by the same rule the sync uses (letters other than Latin, with the placeholders taken out).
 */
final class EveryTextKeyIsEnglishTest extends TestCase
{
    /** The base's TranslationImporter::PLACEHOLDERS, character for character. */
    private const PLACEHOLDERS = '/\{[A-Za-z_][A-Za-z0-9_.]*\}|(?<![A-Za-z0-9]):[A-Za-z_][A-Za-z0-9_]*/';

    /** @return list<string> "file: key" of every key that is not English */
    private function notEnglish(string $file, array $texts, string $prefix = ''): array
    {
        $bad = [];
        foreach ($texts as $key => $value) {
            if (is_array($value)) {
                array_push($bad, ...$this->notEnglish($file, $value, $prefix . $key . '.'));
            } elseif (preg_match('/[^\P{L}\p{Latin}]/u', (string) preg_replace(self::PLACEHOLDERS, '', (string) $key)) === 1) {
                $bad[] = "{$file}: {$prefix}{$key}";
            }
        }

        return $bad;
    }

    public function test_every_key_of_the_text_files_is_english(): void
    {
        $root = base_path('Modules/Family/Resources');
        $bad = [];
        $read = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('#/(lang|i18n)/#', $path)) {
                continue;
            }
            if (str_ends_with($path, '.json')) {
                $texts = json_decode((string) file_get_contents($path), true);
            } elseif (str_ends_with($path, '.php')) {
                $texts = require $path;
            } else {
                continue;
            }
            if (! is_array($texts)) {
                continue;
            }
            $read++;
            array_push($bad, ...$this->notEnglish(substr($path, strlen($root) + 1), $texts));
        }

        $this->assertGreaterThan(0, $read, 'no text file was read');
        $this->assertSame([], $bad, 'a key that is not English is refused by the text sync and its translation never arrives');
    }
}
