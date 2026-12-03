<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use Tests\TestCase;

/**
 * The app shows a refusal text per field (the key is the English sentence). Each one has its Arabic in the feature's own
 * Resources/i18n/app, which the app texts import reads: a missing one shows English to an Arabic user.
 */
final class RefusalTextsHaveArabicTest extends TestCase
{
    private const KEYS = [
        'Your message was not sent: "{word}" is not allowed.',
        '"{word}" is not allowed here. Please change it and try again.',
        'The name has a word that is not allowed: "{word}". Please change it.',
        'Your comment was not posted: "{word}" is not allowed.',
        'Your reel was not posted: "{word}" is not allowed in its caption.',
        'Your moment was not posted: "{word}" is not allowed.',
    ];

    public function test_every_refusal_text_has_an_arabic_that_keeps_the_word(): void
    {
        $file = base_path('Modules/WordFilter/Resources/i18n/app/ar.json');
        $ar = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        foreach (self::KEYS as $key) {
            $this->assertArrayHasKey($key, $ar, "no Arabic for: {$key}");
            $this->assertNotSame('', trim((string) $ar[$key]));
            $this->assertStringContainsString('{word}', $ar[$key], "the word is lost in: {$key}");
            $this->assertNotSame($key, $ar[$key]);
        }
    }
}
