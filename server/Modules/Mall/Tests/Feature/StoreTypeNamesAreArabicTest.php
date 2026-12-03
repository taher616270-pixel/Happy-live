<?php

namespace Modules\Mall\Tests\Feature;

use Modules\Mall\Enums\WareType;
use Modules\Mall\Services\StoreTypes;
use Tests\TestCase;

/**
 * Every kind the store sells has a name in Arabic where the words ship, in plain Arabic and the same name in the panel and in the app: the tab "Entrance Banner" showed
 * in English on an Arabic screen because the app asked for a key the Arabic bundle did not have. Read from the files the words ship in (the translation
 * system imports them on appgo:sync / migrate), so this does not depend on the database having been synced.
 */
class StoreTypeNamesAreArabicTest extends TestCase
{
    private function words(string $path): array
    {
        return json_decode((string) file_get_contents(module_path('Mall', $path)), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_kind_the_store_sells_is_named_in_arabic_in_the_panel_words(): void
    {
        $ar = $this->words('Resources/lang/ar.json');
        $en = $this->words('Resources/lang/en.json');

        foreach (array_keys(StoreTypes::OWN_KINDS) as $type) {
            $key = WareType::from($type)->key();
            $this->assertNotSame('', trim((string) ($ar[$key] ?? '')), "ar.json has no '{$key}' (kind {$type})");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$key], "'{$key}' is not Arabic in ar.json");
            $this->assertNotSame($en[$key] ?? null, $ar[$key], "'{$key}' is the English text in ar.json");
        }
    }

    public function test_every_text_of_the_apps_store_is_arabic_in_the_apps_bundle_file(): void
    {
        $ar = $this->words('Resources/i18n/app/ar.json');

        foreach ($ar as $english => $arabic) {
            $this->assertNotSame('', trim((string) $arabic), "'{$english}' has an empty Arabic text");
            $this->assertNotSame($english, $arabic, "'{$english}' is not translated");
            if ($english !== 'x{count}') {   // the multiplication sign is not a word
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic, "'{$english}' has no Arabic letter: {$arabic}");
            }
        }
    }

    public function test_the_wabble_has_one_arabic_name_everywhere(): void
    {
        $panel = $this->words('Resources/lang/ar.json');
        $app = $this->words('Resources/i18n/app/ar.json');

        $this->assertSame('الوابل', $panel[WareType::Wabble->key()], 'the owner\'s word for type 12 in the panel');
        $this->assertSame($panel[WareType::Wabble->key()], $app['Entrance Banner'], 'the app names the tab with the panel\'s word');
        $this->assertArrayNotHasKey('Wabble', $app, 'the old key the app no longer asks for');
    }
}
