<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Services\RoomModeService;
use Tests\TestCase;

/** The mode under the room name in the panel's room profile. */
class RoomProfileModeLabelTest extends TestCase
{
    public function test_the_profile_label_is_the_label_for_a_known_mode_the_seat_count_for_0_and_4_and_a_dash_for_the_rest(): void
    {
        $this->assertSame(__(RoomModeService::MODES['1']['label']), RoomModeService::profileLabel(1));
        $this->assertSame(__(RoomModeService::MODES['3']['label']), RoomModeService::profileLabel('3'));
        $this->assertSame('10 ' . __('seats'), RoomModeService::profileLabel(0));
        $this->assertSame('4 ' . __('seats'), RoomModeService::profileLabel('4'));
        $this->assertSame('—', RoomModeService::profileLabel(99));
        $this->assertSame('—', RoomModeService::profileLabel(null));
    }
}
