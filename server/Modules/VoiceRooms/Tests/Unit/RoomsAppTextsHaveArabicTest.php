<?php

namespace Modules\VoiceRooms\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The texts the rooms draw in the app that no other feature translates: each has its Arabic in the rooms' own app file (the app used to
 * show them in English to an Arabic reader).
 */
class RoomsAppTextsHaveArabicTest extends TestCase
{
    private const KEYS = [
        'Empty', 'Joined', 'Voice rooms', 'No voice rooms here right now', 'When a room opens in this country it will appear here',
        'No countries available right now', 'Explore', 'CP', 'Trending', 'Room background', 'Minimize', 'Host', 'Admin', 'Lucky Box', 'This feature is not available yet.',
    ];

    public function test_every_rooms_text_has_an_arabic_in_the_rooms_own_file(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach (self::KEYS as $key) {
            $this->assertArrayHasKey($key, $ar, "no Arabic for '{$key}'");
            $this->assertNotSame('', trim((string) $ar[$key]), "the Arabic of '{$key}' is empty");
            $this->assertNotSame($key, $ar[$key], "the Arabic of '{$key}' is the English");
        }
    }
}
