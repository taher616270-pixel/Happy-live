<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The app names the rock-paper-scissors quick game by the English key `Rock Paper Scissors`: the module's Arabic texts must carry it.
 * The English file has no entry for it (an English key is its own text), so that file must not hold a wrong one either.
 */
final class RockPaperScissorsArabicTest extends TestCase
{
    private const KEY = 'Rock Paper Scissors';

    private function load(string $file): array
    {
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/i18n/app/' . $file), true);
        $this->assertIsArray($data, $file);

        return $data;
    }

    public function test_arabic_has_the_key_with_a_real_text(): void
    {
        $ar = $this->load('ar.json');

        $this->assertArrayHasKey(self::KEY, $ar);
        $this->assertSame('حجر ورقة مقص', $ar[self::KEY]);
    }

    public function test_english_file_does_not_hold_a_different_text_for_the_key(): void
    {
        $en = $this->load('en.json');

        $this->assertSame(self::KEY, $en[self::KEY] ?? self::KEY);
    }
}
