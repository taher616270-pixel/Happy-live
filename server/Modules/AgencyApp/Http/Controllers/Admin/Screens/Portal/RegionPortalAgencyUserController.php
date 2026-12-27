<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal;

use Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalAgencyUsersController;

/** The region portal's copy of the one shared screen PortalAgencyUsersController: the portal key is the whole difference. */
class RegionPortalAgencyUserController extends PortalAgencyUsersController
{
    protected string $portalKey = 'region';
}
