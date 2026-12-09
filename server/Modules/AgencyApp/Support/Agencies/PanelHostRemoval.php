<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Agencies;

use App\Admin\Support\PanelActor;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Support\Roles\AgencyMembershipRefused;

/**
 * Taking a host out of his agency from the panel (Mariam's review of 1.7.74, Salim's call 11-16): since leaving is a transfer, the removal
 * settles the agency and moves the host's progress, so a panel account removes only inside its reach. The platform admin (and his staff)
 * reaches every agency; a country or region manager the agencies of his countries (PortalScope); an account that reaches no country, none.
 */
final class PanelHostRemoval
{
    /** the panel accounts whose reach is their countries (the portals); every other panel account is the platform's (its permission decides) */
    private const PORTAL_TYPES = ['country', 'region'];

    public static function assertInReach(User $host): void
    {
        $actor = PanelActor::current();
        if ($actor === null) {
            throw new AgencyMembershipRefused(__('agencyapp::api.cannot_remove_user'));
        }
        if (! in_array((string) $actor->type, self::PORTAL_TYPES, true)) {
            return;
        }
        $areas = array_values(array_filter(array_map('intval', \App\Support\Scope\PortalScope::current()->areaIds()), fn (int $id): bool => $id > 0));
        $country = (int) Agency::query()->whereKey((int) $host->agency_id)->value('country_id');
        if ($areas === [] || $country <= 0 || ! in_array($country, $areas, true)) {
            throw new AgencyMembershipRefused(__('agencyapp::api.cannot_remove_user'));
        }
    }
}
