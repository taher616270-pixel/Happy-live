<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal;

use Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalHostTargetsController;

/** The country portal's copy of the hosts' targets (PortalHostTargetsController): the portal key is the whole difference; the hosts screen's permission. */
class CountryPortalHostTargetsController extends PortalHostTargetsController
{
    public $permission_name = 'host';

    protected string $portalKey = 'country';
}
