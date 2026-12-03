<?php

namespace Modules\VoiceRooms\Admin\Controllers\Screens;

use Modules\VoiceRooms\Admin\Controllers\Concerns\RoomsPortalTrait;
use App\Admin\Controllers\MainController;

/**
 * The rooms screen: one class for the country and region portals (#447 phase 2, wave B). The reads come from PortalScopedReads
 * (PortalScope), so what is left of the two shells is which portal's URL a row links to and whether the screen is read-only
 * (#344: a region manager only writes its own accounts, rooms are view-only for region).
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag must never depend
 * on who is asking. A subclass that forgets it fails on first use instead of becoming writable.
 */
abstract class PortalRoomsController extends MainController
{
    use RoomsPortalTrait;

    public $permission_name = 'rooms';

    /** 'country' or 'region' */
    protected string $portalKey;

    protected function roomsPortalIsReadOnly(): bool
    {
        return match ($this->portalKey) {
            'country' => false,
            'region' => true,
        };
    }

    protected function portalRoomShowUrl($id): string
    {
        return url("{$this->portalKey}/rooms/{$id}");
    }
}
