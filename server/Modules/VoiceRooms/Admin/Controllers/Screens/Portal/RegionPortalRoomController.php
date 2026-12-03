<?php

namespace Modules\VoiceRooms\Admin\Controllers\Screens\Portal;

use Modules\VoiceRooms\Admin\Controllers\Screens\PortalRoomsController;

/** The region portal's copy of the one shared screen PortalRoomsController: the portal key is the whole difference. */
class RegionPortalRoomController extends PortalRoomsController
{
    protected string $portalKey = 'region';
}
