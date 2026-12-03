<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The names of our company and its products (UTD Stream, UTD Games, UTD Software Solutions) are never translated, in any language: a text
 * that names one carries it as it is, spelled as it is (not UTD-STREAM, not a transliteration). Read on the texts of the live feature and of
 * its three add-ons (the panel's and the app's).
 */
class UtdNamesAreNeverTranslatedTest extends TestCase
{
    private const NAMES = ['UTD Stream', 'UTD Games', 'UTD Software Solutions'];

    /** @return list<string> */
    private function files(): array
    {
        $files = [];
        foreach (['Live', 'LivePk', 'TaskStream', 'LiveBeauty'] as $module) {
            foreach (['Resources/lang/*.json', 'Resources/i18n/app/*.json', 'Resources/lang/*/*.php'] as $pattern) {
                $files = array_merge($files, glob(__DIR__ . '/../../../' . $module . '/' . $pattern) ?: []);
            }
        }

        return $files;
    }

    /** @return array<string, string> key => text of every file (a php file: its flat strings) */
    private function texts(string $file): array
    {
        if (str_ends_with($file, '.json')) {
            return (array) json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        }

        return (array) require $file;
    }

    public function test_there_are_texts_to_read(): void
    {
        $this->assertNotEmpty($this->files());
    }

    public function test_a_text_that_names_a_utd_product_keeps_the_name_as_it_is(): void
    {
        $bad = [];
        foreach ($this->files() as $file) {
            foreach ($this->texts($file) as $key => $value) {
                if (! is_string($value)) {
                    continue;
                }
                foreach (self::NAMES as $name) {
                    if (str_contains((string) $key, $name) && ! str_contains($value, $name)) {
                        $bad[] = basename(dirname($file)) . '/' . basename($file) . ": '{$key}' => '{$value}' (lost {$name})";
                    }
                }
                if (preg_match('/UTD[-_ ]?STREAM/', $value) && ! str_contains($value, 'UTD Stream')) {
                    $bad[] = basename($file) . ": '{$key}' spells the name wrong: '{$value}'";
                }
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_no_text_turns_the_name_into_the_words_of_a_language(): void
    {
        $bad = [];
        foreach ($this->files() as $file) {
            foreach ($this->texts($file) as $key => $value) {
                if (is_string($value) && preg_match('/بث UTD|UTD بث|يوتي دي/u', $value)) {
                    $bad[] = basename($file) . ": '{$key}' => '{$value}'";
                }
            }
        }

        $this->assertSame([], $bad);
    }
}
