<?php

namespace Modules\VoiceRooms\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Each room mode names itself in the app with one English key (the app shows its Arabic from the mode's own i18n file): the name a mode
 * module ships must have an Arabic text there, and the old long key of the cinema must not be left behind.
 */
class RoomModeNamesHaveArabicTest extends TestCase
{
    /** The owner's names (11-27): the ordinary modes are named by their seat count, the 8-seat mode is the Arab Majlis; the special modes keep their own names. */
    private const NAMES = [
        'RoomMode8' => ['Arab Majlis', 'المجلس العربي'],
        'RoomMode12' => ['12 Seats', '12 كرسي'],
        'RoomMode22' => ['22 Seats', '22 كرسي'],
        'RoomModeCp' => ['CP', 'الـCP'],
        'RoomModeDate' => ['Date', 'موعد'],
        'RoomModeParty' => ['16 Seats', '16 كرسي'],
        'RoomModeStar20' => ['20 Seats', '20 كرسي'],
        'RoomModeStar30' => ['30 Seats', '30 كرسي'],
        'RoomModeStar40' => ['40 Seats', '40 كرسي'],
        'RoomCinema' => ['Cinema', 'سينما'],
    ];

    private function arabic(string $module): array
    {
        $path = dirname(__DIR__, 3) . "/{$module}/Resources/i18n/app/ar.json";
        $this->assertFileExists($path, "{$module} ships no Arabic app texts");

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_mode_name_has_an_arabic_text_in_its_own_module(): void
    {
        foreach (self::NAMES as $module => [$name, $arabic]) {
            $texts = $this->arabic($module);
            $this->assertArrayHasKey($name, $texts, "{$module}: no Arabic for the mode name '{$name}'");
            $this->assertNotSame('', trim((string) $texts[$name]), "{$module}: '{$name}' is empty");
            $this->assertSame($arabic, $texts[$name], "{$module}: '{$name}' is not the owner table's Arabic (11-16)");
        }
    }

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

    public function test_no_mode_keeps_an_old_name_in_its_arabic_file(): void
    {
        foreach (['RoomModeParty' => 'Party', 'RoomMode12' => 'Majlis', 'RoomMode22' => 'Stage', 'RoomMode8' => 'Chat', 'RoomModeStar20' => 'Star 20', 'RoomModeStar30' => 'Star 30', 'RoomModeStar40' => 'Star 40'] as $module => $old) {
            $this->assertArrayNotHasKey($old, $this->arabic($module), "{$module}: the old name '{$old}' is still there");
        }
    }

    public function test_the_cinema_keeps_no_old_long_name(): void
    {
        $this->assertArrayNotHasKey('Cinema Mode', $this->arabic('RoomCinema'));
    }
}
