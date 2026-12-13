<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal;

use Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalShippingAgenciesController;

/** The country portal's copy of the one shared screen PortalShippingAgenciesController: the portal key is the whole difference. */
class CountryPortalAppearChargerAgencyController extends PortalShippingAgenciesController
{
    protected string $portalKey = 'country';
}
