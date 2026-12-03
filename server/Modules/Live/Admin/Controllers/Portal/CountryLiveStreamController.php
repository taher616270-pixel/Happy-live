<?php

namespace Modules\Live\Admin\Controllers\Portal;

use Modules\Live\Admin\Controllers\Screens\PortalLiveStreamsController;

/** An alias of the one shared screen (#447): kept because the route table names this class; see PortalLiveStreamsController. */
class CountryLiveStreamController extends PortalLiveStreamsController
{
    public $permission_name = 'live-rooms';
    protected string $portalKey = 'country';
}
