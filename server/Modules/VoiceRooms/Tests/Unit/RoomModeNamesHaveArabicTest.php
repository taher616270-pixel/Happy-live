<?php

namespace Modules\VoiceRooms\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The rooms' own app texts have their Arabic. Each room mode module checks its own name's Arabic in its own repo (a mode is an add-on;
 * this test used to read every mode module's file next to the rooms', which are not there without them).
 */
class RoomModeNamesHaveArabicTest extends TestCase
{
    public function test_the_default_layout_is_named_by_its_seat_count(): void
    {
        $texts = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/VoiceRooms/Resources/i18n/app/ar.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('9 كراسي', $texts['9 Seats'] ?? null);
    }

    public function test_the_quick_games_title_of_the_interactions_sheet_is_translated(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/VoiceRooms/Resources/i18n/app/ar.json'), true, flags: JSON_THROW_ON_ERROR);
        $en = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/VoiceRooms/Resources/i18n/app/en.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('الألعاب السريعة', $ar['voice_rooms.quick_games.title'] ?? null);
        $this->assertSame('Quick Games', $en['voice_rooms.quick_games.title'] ?? null);
    }
}
