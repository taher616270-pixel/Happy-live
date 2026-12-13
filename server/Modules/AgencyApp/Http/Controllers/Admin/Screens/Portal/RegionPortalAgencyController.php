<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal;

use Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalAgenciesController;

/** The region portal's copy of the one shared screen PortalAgenciesController: the portal key is the whole difference. */
class RegionPortalAgencyController extends PortalAgenciesController
{
    protected string $portalKey = 'region';
}
