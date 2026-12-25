<?php

namespace Modules\VoiceRooms\Tests\Support;

use Modules\VoiceRooms\Services\RoomModeService;

/**
 * The room modes other than the default layout belong to their add-ons: a mode exists on a server only while its add-on has registered it at
 * boot. The tests that exercise the panel's mode pages, the mode switch and the per-mode pictures need several modes to work on, so they register
 * the modes the rooms know the way an add-on does (RoomModeService::register), and the registry is given back when the test ends.
 */
trait RegistersRoomModes
{
    protected function setUpRegistersRoomModes(): void
    {
        $registry = new \ReflectionProperty(RoomModeService::class, 'installed');
        $before = $registry->getValue();
        $this->beforeApplicationDestroyed(fn () => $registry->setValue(null, $before));
        foreach (array_keys(RoomModeService::MODES) as $id) {
            RoomModeService::register($id);
        }
        RoomModeService::forgetMeta();
    }
}
