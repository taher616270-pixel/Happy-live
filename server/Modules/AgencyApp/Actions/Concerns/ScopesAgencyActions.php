<?php

namespace Modules\AgencyApp\Actions\Concerns;

use App\Helpers\Common;
use App\Http\Middleware\AuthenticateWeb;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Support\Facades\Auth;

/**
 * Tenancy check shared by the agency row actions.
 *
 * These run through laravel-admin's _handle_action_ endpoint, which bypasses
 * the controller guards and trusts ids supplied by the client, so each action
 * has to re-establish scope for itself. ChangeUsersAgencyAction was given this
 * check after a security review; ChangeAgencyAction — which moves a single user
 * rather than a whole agency's members — was not, and so still accepted any
 * agency id from outside the actor's tenancy. Keeping the rule in one place is
 * why that divergence could happen at all.
 */
trait ScopesAgencyActions
{
    /** Whether the given agency falls within the authenticated admin's tenancy. */
    protected function agencyInScope($user, ?Agency $agency): bool
    {
        if (!$agency) {
            return false;
        }

        if (in_array($user->type, ['region', 'sub_region'], true)) {
            return in_array((int) $agency->country_id, array_map('intval', Common::areaIds()), true);
        }

        // country / sub_country cannot be served by areaCountries(), and that is
        // measured, not assumed: Common::resolveRegionAccount() resolves only
        // RegionAccount and SubRegionAccount, so for a country manager
        // areaCountries() -- and therefore filterCountryIds() -- answers [], and
        // [] means "no restriction" to every caller of it. Using it here would
        // fail OPEN for exactly the type this branch exists for.
        //
        // Their portal reads admin_users.country_id instead, in one shape
        // everywhere: AgencyController::constrainAgenciesToPortal():29,
        // AgencyUserController:39, AppearChargerAgencyController:26,
        // BdController:43, HomeController:17.
        if (in_array($user->type, ['country', 'sub_country'], true)) {
            // its own country's agencies only; never an agency it is named the BD of (owner 11-12: approving is the agency's or the admin's)
            return $user->country_id && (int) $agency->country_id === (int) $user->country_id;
        }

        return false;
    }

    /**
     * Narrows an Agency query builder to the same tenancy agencyInScope()
     * checks one row at a time, for building option lists (#359: the
     * ChangeUsersAgencyAction modal listed every agency on the platform,
     * unscoped, to every actor - the server-side agencyInScope() re-check in
     * handle() already refused a foreign id, but the list itself was never
     * narrowed). Kept as one method so the two never drift apart again.
     */
    protected function scopeAgenciesToActor($query, $user)
    {
        if ($this->actorIsUnrestricted($user)) {
            return $query;
        }

        if (in_array($user->type, ['region', 'sub_region'], true)) {
            return $query->whereIn('country_id', array_map('intval', Common::areaIds()));
        }

        if (in_array($user->type, ['country', 'sub_country'], true)) {
            return $user->country_id ? $query->where('country_id', (int) $user->country_id) : $query->whereRaw('1 = 0');
        }

        // Unrecognised type: no branch above applies to it in agencyInScope()
        // either (it falls through to `return false`), so fail closed here
        // the same way, rather than leak every agency to an unhandled type.
        return $query->whereRaw('1 = 0');
    }

    /**
     * Whether the actor may decide this agency APPLICATION. Owner 11-12: an application is approved or refused by the platform admin from
     * the panel only (a host's request to join is the agency's own, in the app) - never by a BD, nor by a country or region account (the
     * country portal's request screen, which listed the applications whose bd_id was the signed-in account, is gone). A staff account of
     * the platform panel decides the applications its own request grid shows: every one when its country filter is empty, else those of
     * its countries (Common::filteredAreaIds(), where [] means "all").
     */
    protected function agencyRequestInScope($user, $agency): bool
    {
        if (!$user || !$agency instanceof Agency) {
            return false;
        }

        if ($this->actorIsUnrestricted($user)) {
            return true;
        }

        // A preview/staff account is created with a NULL type, which the portal
        // map folds into 'employee'.
        if (!in_array($user->type ?? 'employee', AuthenticateWeb::typesOwnedBy('admin'), true)) {
            return false;
        }

        $scope = Common::filteredAreaIds();

        return $scope === []
            || in_array((int) $agency->country_id, array_map('intval', $scope), true);
    }

    /**
     * Super admins are unrestricted so the shared main-admin panel is unaffected.
     *
     * A tenant portal account is never one, even holding `*` (a portal role
     * carried it before role saving was scoped - see Common::canPreviewRegion):
     * these actions are reachable from the country and region executors, and
     * `*` there would lift the tenancy check this trait exists for.
     */
    protected function actorIsUnrestricted($user): bool
    {
        return $user
            && AuthenticateWeb::panelOwnsType('admin', $user->type)
            && ($user->isAdministrator() || $user->can('*'));
    }
}
