<?php

namespace Modules\VoiceRooms\Tests\Feature\Boot;

use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/**
 * The rooms show a figure and a board inside the country pages of the administrative positions, but a server may run the rooms without that feature:
 * the provider must not touch its classes then (an unguarded call took a whole site down with a 502 while the rooms booted).
 */
class RoomsBootWithoutAdminPositionsTest extends TestCase
{
    public function test_without_the_positions_the_rooms_register_nothing_and_do_not_load_their_classes(): void
    {
        // a class that is never loaded when the positions are absent: the registration is skipped before RoomsAreaSources (which imports them) is even autoloaded
        $loadedBefore = class_exists(\Modules\VoiceRooms\Services\RoomsAreaSources::class, false);

        VoiceRoomsServiceProvider::registerAreaSources(false);

        $this->assertSame($loadedBefore, class_exists(\Modules\VoiceRooms\Services\RoomsAreaSources::class, false));
        if (class_exists(\Modules\AdminPositions\Support\Area\AreaFigures::class)) {
            \Modules\AdminPositions\Support\Area\AreaFigures::flush();
            VoiceRoomsServiceProvider::registerAreaSources(false);
            $this->assertFalse(\Modules\AdminPositions\Support\Area\AreaFigures::has('rooms'));
        }
    }

    public function test_with_the_positions_the_rooms_figure_is_registered(): void
    {
        if (! class_exists(\Modules\AdminPositions\Support\Area\AreaFigures::class)) {
            $this->markTestSkipped('needs the AdminPositions feature installed');
        }
        \Modules\AdminPositions\Support\Area\AreaFigures::flush();

        VoiceRoomsServiceProvider::registerAreaSources(true);

        $this->assertTrue(\Modules\AdminPositions\Support\Area\AreaFigures::has('rooms'));
    }

    public function test_the_boot_of_the_rooms_registers_the_figure_exactly_when_the_positions_are_installed(): void
    {
        $positions = class_exists(\Modules\AdminPositions\Support\Area\AreaBoards::class);
        if ($positions) {
            \Modules\AdminPositions\Support\Area\AreaFigures::flush();
            \Modules\AdminPositions\Support\Area\AreaBoards::flush();
        }

        (new VoiceRoomsServiceProvider($this->app))->boot();

        if ($positions) {
            $this->assertTrue(\Modules\AdminPositions\Support\Area\AreaFigures::has('rooms'));
            $this->assertTrue(\Modules\AdminPositions\Support\Area\AreaBoards::has('topRooms'));
        } else {
            $this->assertFalse(class_exists(\Modules\VoiceRooms\Services\RoomsAreaSources::class, false), 'the rooms never loaded their area sources');
        }
    }
}
