<?php

namespace Modules\Chat\Tests\Unit;

use App\Support\I18n\Glossary;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ChatTextsKeepTheTechnicalTermsTest extends TestCase
{
    public function test_no_translation_loses_a_word_that_is_written_in_english_in_every_language(): void
    {
        $lost = [];
        $files = 0;
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/Resources', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if ($file->getExtension() !== 'json' || $file->getBasename() === 'en.json') {
                continue;
            }
            $texts = json_decode((string) file_get_contents($file->getPathname()), true);
            $this->assertIsArray($texts, $file->getPathname() . ' is not a JSON object');
            $files++;
            foreach ($texts as $source => $text) {
                if (! is_string($text)) {
                    continue;
                }
                foreach (Glossary::termsLost((string) $source, $text) as $term) {
                    $lost[] = $file->getBasename() . ': ' . $source . ' [' . $term . ']';
                }
            }
        }

        $this->assertGreaterThan(0, $files, 'no translation file was read');
        $this->assertSame([], $lost, "A translation lost a word that stays English:\n" . implode("\n", $lost));
    }
}
