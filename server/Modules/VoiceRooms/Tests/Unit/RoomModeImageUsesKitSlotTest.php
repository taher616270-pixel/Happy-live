<?php

namespace Modules\VoiceRooms\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The card picture of a mode in the Room Modes tab is drawn like the mic pictures under it: the kit's image slot with its styled "Choose file"
 * button, not a bare browser file input.
 */
class RoomModeImageUsesKitSlotTest extends TestCase
{
    public function test_the_mode_image_is_a_kit_image_slot_and_not_a_bare_file_input(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/Resources/views/admin/room_settings.blade.php');

        $this->assertStringContainsString("<x-panel.image-slot :label=\"__('Mode image')\" :name=\"'mode_image_' . \$id\"", $view);
        $this->assertStringNotContainsString('type="file" id="mode_image_', $view);
    }
}
