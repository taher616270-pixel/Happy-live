<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal;

use Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalHostTargetsController;

/** The region portal's copy of the hosts' targets (PortalHostTargetsController): the portal key is the whole difference; the hosts screen's permission. */
class RegionPortalHostTargetsController extends PortalHostTargetsController
{
    public $permission_name = 'host';

    protected string $portalKey = 'region';
}
