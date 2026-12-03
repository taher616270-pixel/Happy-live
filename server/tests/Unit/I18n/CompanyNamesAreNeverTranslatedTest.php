<?php

declare(strict_types=1);

namespace Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The names of the company are never translated (owner's rule 11-10): UTD Stream, UTD Games and UTD Software Solutions stay as they are in every language.
 * In the Arabic text files of the base and of the features, a key that holds one of these names has a value that holds the very same name, in Latin
 * letters ("بث UTD" for "UTD Stream" fails).
 */
final class CompanyNamesAreNeverTranslatedTest extends TestCase
{
    private const NAMES = ['UTD Stream', 'UTD Games', 'UTD Software Solutions'];

    public function test_a_company_name_in_a_key_stays_in_its_arabic_text(): void
    {
        $root = dirname(__DIR__, 3);
        $files = array_merge(
            [$root . '/resources/lang/ar.json', $root . '/database/i18n/app/ar.json'],
            glob($root . '/Modules/*/Resources/lang/ar.json') ?: [],
            glob($root . '/Modules/*/Resources/i18n/app/ar.json') ?: [],
            glob($root . '/resources/lang/ar/*.php') ?: [],
            glob($root . '/Modules/*/Resources/lang/ar/*.php') ?: [],
        );

        $bad = [];
        $read = 0;
        foreach ($files as $file) {
            if (! is_file($file)) {
                continue;
            }
            $data = str_ends_with($file, '.json') ? json_decode((string) file_get_contents($file), true) : (include $file);
            if (! is_array($data)) {
                continue;
            }
            $read++;
            $this->walk($data, '', substr(str_replace(chr(92), '/', $file), strlen(str_replace(chr(92), '/', $root)) + 1), $bad);
        }

        $this->assertGreaterThan(10, $read, 'the Arabic files were read');
        $this->assertSame([], $bad, "The name of the company is not translated. Keep it as it is in the text:\n" . implode("\n", $bad));
    }

    /** @param array<string,mixed> $data @param list<string> $bad */
    private function walk(array $data, string $prefix, string $file, array &$bad): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $this->walk($value, $prefix . $key . '.', $file, $bad);

                continue;
            }
            if (! is_string($value)) {
                continue;
            }
            foreach (self::NAMES as $name) {
                if (stripos((string) $key, $name) !== false && stripos($value, $name) === false) {
                    $bad[] = $file . ': ' . $prefix . $key . ' => ' . $value;
                }
            }
        }
    }
}
