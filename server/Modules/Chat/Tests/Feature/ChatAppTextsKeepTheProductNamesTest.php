<?php

namespace Modules\Chat\Tests\Feature;

use App\Support\I18n\Glossary;
use Tests\TestCase;

/**
 * The names of the products are written in English in every language (Glossary::KEEP). The importer takes the app texts of a feature as they are,
 * so a name translated here reaches the phone: the button of a phone number in a chat said "واتساب".
 */
final class ChatAppTextsKeepTheProductNamesTest extends TestCase
{
    public function test_the_arabic_text_of_the_app_keeps_every_product_name_in_english(): void
    {
        $texts = (array) json_decode((string) file_get_contents(base_path('Modules/Chat/Resources/i18n/app/ar.json')), true);
        $this->assertArrayHasKey('WhatsApp', $texts);

        $translated = [];
        foreach ($texts as $source => $text) {
            $lost = array_values(array_diff(Glossary::termsLost((string) $source, (string) $text), Glossary::KEEP_TECHNICAL));
            if ($lost !== []) {
                $translated[] = "{$source} => {$text} (" . implode(', ', $lost) . ')';
            }
        }

        $this->assertSame([], $translated, "A product name was translated:\n" . implode("\n", $translated));
    }
}
