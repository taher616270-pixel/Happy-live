<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The profile of an app user in the tenant / feature portals (Screens\PortalUsersController::show, resources/views/panel/partials/portal-user-profile):
 * the kit's profile header over a tab strip, and the body of ONE tab - the active one (?tab=<key>), like the platform admin's profile.
 *
 * The tabs are the features' (ProfileTabs, surfaces 'portal-profile' and 'portal-profile-manager': a feature's reports, logs, items
 * and figures). Nothing here names a feature: a tab nobody registered has no button and no body, and the
 * page opens on the first tab the portal has.
 */
final class PortalProfile
{
    /**
     * @return array<string, array{label:string,order:int,render:\Closure,opensFirst:bool}> key => tab, in the order of the strip
     */
    public static function tabs(string $portal, User $user, ?object $admin): array
    {
        $tabs = [];
        foreach (ProfileTabs::forPortal($portal, $admin) as $tab) {
            if (isset($tab['visibleFor']) && ! ($tab['visibleFor'])($user)) {
                continue;
            }
            $tabs[$tab['key']] = ['label' => $tab['label'], 'order' => $tab['order'], 'render' => $tab['render'], 'opensFirst' => (bool) ($tab['opensFirst'] ?? false)];
        }
        uasort($tabs, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $tabs;
    }

    /** the tab to draw: the one the URL names when this portal has it for this admin, else the portal's own first choice (its registration's profile.opens_on), else the first tab */
    public static function active(array $tabs, mixed $requested, string $portal): string
    {
        if (is_string($requested) && isset($tabs[$requested])) {
            return $requested;
        }
        $first = \App\Http\Middleware\AuthenticateWeb::portalProfile($portal)['opens_on'];

        if ($first !== null && isset($tabs[$first])) {
            return $first;
        }

        // the tab a feature registered as the one the profile opens on, else the first tab
        foreach ($tabs as $key => $tab) {
            if ($tab['opensFirst'] ?? false) {
                return (string) $key;
            }
        }

        return (string) array_key_first($tabs);
    }
}
