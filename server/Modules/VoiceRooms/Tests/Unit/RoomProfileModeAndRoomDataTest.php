<?php

namespace Modules\VoiceRooms\Tests\Unit;

use Modules\VoiceRooms\Services\RoomModeService;
use PHPUnit\Framework\TestCase;

/**
 * 1.5.200: the room profile of the panel names the mode by its translated label and shows a dash for an empty value (it read "Mode ?" and "N/A");
 * the in-room data channel is the rooms' own class, and the rooms no longer require the room_data feature.
 */
class RoomProfileModeAndRoomDataTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function test_the_profile_header_has_no_raw_placeholders_and_names_the_mode_by_its_label(): void
    {
        $view = (string) file_get_contents($this->root() . '/Resources/views/room_profile.blade.php');

        $this->assertStringNotContainsString("'N/A'", $view);
        $this->assertStringNotContainsString("?? '?'", $view);
        $this->assertStringContainsString('RoomModeService::profileLabel($room->mode)', $view);
    }

    public function test_every_mode_label_and_the_word_mode_have_an_arabic_text_for_the_profile(): void
    {
        $ar = json_decode((string) file_get_contents($this->root() . '/Resources/lang/ar.json'), true);

        $this->assertSame('الوضع', $ar['Mode'] ?? null);
        foreach (RoomModeService::MODES as $id => $mode) {
            $this->assertArrayHasKey($mode['label'], $ar, "mode {$id} has no Arabic label");
        }
    }

    public function test_the_room_data_channel_is_the_rooms_own_and_room_data_is_not_required(): void
    {
        $this->assertTrue(class_exists(\Modules\VoiceRooms\Support\RoomData::class));

        $feature = json_decode((string) file_get_contents($this->root() . '/feature.json'), true);
        $this->assertNotContains('room_data@^1', $feature['requires']);

        $stale = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root(), \RecursiveDirectoryIterator::SKIP_DOTS));
        $old = 'Modules' . chr(92) . 'RoomData' . chr(92);
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php') && ! str_contains($file->getPathname(), 'RoomProfileModeAndRoomDataTest')
                && str_contains((string) file_get_contents($file->getPathname()), $old)) {
                $stale[] = $file->getFilename();
            }
        }
        $this->assertSame([], $stale);
    }

    public function test_the_dead_game_helpers_and_the_game_payload_key_are_gone(): void
    {
        $helper = (string) file_get_contents($this->root() . '/Helpers/RoomHelper.php');
        $this->assertStringNotContainsString('gameWhoWin', $helper);

        foreach (['RoomResource', 'NowRoomUserResource', 'EnterRoomCollection'] as $resource) {
            $src = (string) file_get_contents($this->root() . "/Http/Resources/Api/V1/{$resource}.php");
            $this->assertStringNotContainsString('room_game.payload', $src, $resource);
        }
    }
}
