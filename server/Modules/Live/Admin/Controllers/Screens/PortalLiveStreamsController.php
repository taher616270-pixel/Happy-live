<?php

namespace Modules\Live\Admin\Controllers\Screens;

use Modules\Live\Admin\Controllers\Concerns\LiveStreamsPortalTrait;
use App\Admin\Controllers\MainController;

/**
 * The live rooms screen: one class for the country and region portals (#447 phase 2, wave B). The reads come from PortalScopedReads
 * (PortalScope), so what is left of the two shells is which portal's URL a row links to and whether the screen is read-only
 * (#344: a region manager only writes its own accounts, rooms are view-only for region).
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag must never depend
 * on who is asking. A subclass that forgets it fails on first use instead of becoming writable.
 */
abstract class PortalLiveStreamsController extends MainController
{
    use LiveStreamsPortalTrait;


    /** 'country' or 'region' */
    protected string $portalKey;

    protected function roomsPortalIsReadOnly(): bool
    {
        return match ($this->portalKey) {
            'country' => false,
            'region' => true,
        };
    }

    protected function streamsUrl(): string
    {
        return url("{$this->portalKey}/live-rooms");
    }

    /** this panel's own page of a user; a panel without one shows the name without a link */
    protected function userUrl(int $id): ?string
    {
        $route = $this->portalKey . '.users.show';

        return \Illuminate\Support\Facades\Route::has($route) ? route($route, ['user' => $id]) : null;
    }

    /**
     * The alias names the permission: country holds 'live-rooms', region is seeded with 'rooms' (see LiveStreamsPortalTrait's
     * docblock). MainController declares $permission_name as null, which would silently build the slug 'browse-' - so an alias
     * that forgets it fails here, at the point every action of the controller passes through, before any grid is built.
     */
    public function getMiddleware()
    {
        if (! is_string($this->permission_name) || $this->permission_name === '') {
            throw new \LogicException(static::class . ' must set $permission_name (country: live-rooms, region: rooms)');
        }

        return parent::getMiddleware();
    }
}
