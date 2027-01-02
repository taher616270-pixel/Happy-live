<?php

namespace Modules\Targets\Tests\Feature\Targets;

use PHPUnit\Framework\TestCase;

/**
 * `Resources/lang/ar.json` and `en.json` held the entry `" ": " "` (a blank key, a blank value). The translations importer refuses an empty
 * one, so the whole file failed to import. No file of the add-on's language folder holds a blank key or a blank value.
 */
class TargetsLangFilesHaveNoEmptyEntryTest extends TestCase
{
    public function test_no_language_file_holds_a_blank_key_or_a_blank_value(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/Resources/lang/*.json') ?: [];
        $this->assertNotEmpty($files, 'the language files of the add-on were not found');

        $blank = [];
        foreach ($files as $file) {
            $entries = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ($entries as $key => $value) {
                if (trim((string) $key) === '' || (is_string($value) && trim($value) === '')) {
                    $blank[] = basename($file) . ': "' . $key . '" => "' . (is_string($value) ? $value : gettype($value)) . '"';
                }
            }
        }

        $this->assertSame([], $blank, "A blank key or value is refused by the importer:\n" . implode("\n", $blank));
    }
}
