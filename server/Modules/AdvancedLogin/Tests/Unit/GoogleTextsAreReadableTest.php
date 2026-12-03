<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The app asks the server for its Arabic texts; a key without a value shows English in an Arabic app, and a value that spells a
 * product name in Arabic breaks the owner's rule that product names stay English in every language (Glossary::KEEP).
 */
final class GoogleTextsAreReadableTest extends TestCase
{
    private const GOOGLE_AR = "\u{062C}\u{0648}\u{062C}\u{0644}"; // the Arabic spelling of the product name

    /** @return array<string, string> */
    private function bundle(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/' . $file), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    public function test_the_sign_in_button_and_the_settings_row_have_an_arabic_text(): void
    {
        $app = $this->bundle('i18n/app/ar.json');

        // AdvancedLoginStrings.signInWithGoogle / googleAccount in the app: the first thing the Arabic welcome screen shows
        foreach (['Sign in with Google', 'Google Account'] as $key) {
            $this->assertArrayHasKey($key, $app, "the app text '$key' has no Arabic in the module's bundle");
            $this->assertNotSame('', trim((string) $app[$key]));
            $this->assertNotSame($key, $app[$key], "'$key' must be translated, not repeated");
        }
    }

    public function test_no_text_spells_the_product_name_in_arabic(): void
    {
        foreach (['i18n/app/ar.json', 'lang/ar.json'] as $file) {
            foreach ($this->bundle($file) as $key => $value) {
                $this->assertStringNotContainsString(self::GOOGLE_AR, (string) $value, "$file '$key' spells Google in Arabic; it stays Google");
            }
        }
    }
}
