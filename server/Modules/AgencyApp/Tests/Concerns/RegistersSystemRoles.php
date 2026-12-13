<?php

namespace Modules\AgencyApp\Tests\Concerns;

use App\Admin\Support\PortalRoles;

/**
 * The panel's system roles are registered by the features that own a position (PortalRoles), so a test of what the panel does with such a role
 * registers the same set itself and does not depend on which features are installed. Each owning
 * feature's own test proves its provider registers its role.
 */
trait RegistersSystemRoles
{
    protected function registerSystemRoles(): void
    {
        PortalRoles::flush();
        PortalRoles::register('agency_app', 'agency', ['holds_role' => false, 'hidden' => true]);
        PortalRoles::register('agency_app', 'agency-owner', ['holds_role' => false, 'hidden' => true]);
    }
}
