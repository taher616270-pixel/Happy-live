<?php

namespace Modules\AgencyApp\Traits;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyUserJob;

/**
 * One source of truth for "may this user read this agency's data".
 *
 * The agency read endpoints took the id straight off the URL and handed it to
 * the repository, so any authenticated account could read any agency - member
 * lists, per-member salaries, per-member gift totals by name and uid. The
 * three questions below were already being answered, correctly but separately,
 * in AgencyAppController::canAccessAgency() and AgencyDetailsResource::
 * canViewWallet(); both now defer to this trait so the rule cannot drift.
 *
 * Ownership is read from agencies.app_owner_id, which is what AgencyService::
 * update() enforces against and what AgencyObserver writes. An agency
 * with a vacant owner seat has app_owner_id NULL, never 0, so a user id can
 * never accidentally match an empty seat. The lookup keeps Agency's global scopes on
 * purpose: a soft-deleted agency, or a shipping agency reached through a host
 * agency route, is not something to hand data out of.
 */
trait AuthorizesAgencyAccess
{
    /**
     * Is this app user a platform admin?
     *
     * The bridge between an app account and a panel account is
     * admin_users.app_id, NOT admin_users.id. app_id is a UNIQUE, nullable
     * column holding a users.id: Admin::user() is belongsTo(User::class,
     * 'app_id'), AdminUsersController validates it as
     * 'unique:admin_users,app_id|exists:users,id', AdminUsersService assigns it
     * from the picked user, and every admin grid filters app_id != 0.
     * admin_users.id is a panel row number bound to nobody.
     *
     * This used to read Admin::find($user->id), which took a users.id and looked
     * it up as admin_users.id. The two tables auto-increment independently over
     * the SAME numeric range, so an app user whose id merely happened to equal
     * the id of an admin row with the 'admin' role was answered yes - a plain
     * account reading and writing every agency through managesAgency().
     *
     * Fails closed by construction: no id, a non-numeric or non-positive id, an
     * unbound row (app_id NULL/0/empty), or a soft-deleted panel account all
     * answer false. The comparison is made as a string against a string column
     * so MySQL cannot coerce '12abc' or ' 12' into a match, and deleted_at is
     * excluded explicitly because Admin does not use SoftDeletes while Bd -
     * which writes the same table - does.
     */
    protected function isAppAdmin($user): bool
    {
        if (!$user) return false;

        $userId = $user->id ?? null;

        if (!is_numeric($userId) || (int) $userId <= 0) return false;

        $admin = Admin::query()
            ->where('app_id', (string) (int) $userId)
            ->whereNull('deleted_at')
            ->first();

        return $admin !== null && $admin->isRole('admin');
    }

    /**
     * Whoever can act on the agency: the platform admin, the owner, or a
     * delegated requestManger. This is the audience for money and for other
     * people's numbers.
     *
     * Ownership is app_owner_id, one column. This used to read
     * agency_manger_id as a second, equal source of the same money access, so
     * whoever that free-form users.id named held the agency's wallet, salaries
     * and members' numbers. Owner decision 2026-09-18 (#100): that capability
     * is the OWNER's and nobody else's. The column is now a mirror of
     * app_owner_id, written by Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner and held
     * there by chk_agencies_manager_is_owner, so reading it granted nothing
     * this line does not already grant - and not reading it means a value that
     * somehow escapes both guards (a raw write on a client server whose
     * migration has not run) still grants nothing here.
     */
    protected function managesAgency($user, $agencyId): bool
    {
        if (!$user || !$agencyId) return false;

        $agencyId = (int) $agencyId;

        if ($this->isAppAdmin($user)) return true;

        if (Agency::query()
            ->where('id', $agencyId)
            ->where('app_owner_id', $user->id)
            ->exists()
        ) {
            return true;
        }

        return AgencyUserJob::where('user_id', $user->id)
            ->where('agency_id', $agencyId)
            ->where('type', 'requestManger')
            ->exists();
    }

    /**
     * The agency's public roster: who runs it and who its top receivers are.
     *
     * Membership is deliberately NOT asked here. Every authenticated account
     * already receives exactly this data, for every agency at once, from
     * Modules/AgencyApp POST /api/agencies/filter, which renders each result
     * through the same AdminsAgencyResource and ReceiverGiftLogResource used
     * by admins/{id} and stars/{id} (FilterAgencyResource::toArray, keys
     * 'admins' and 'star'). Requiring membership on the paginated versions
     * therefore concealed nothing - it only made the two buttons on the
     * visit-an-agency screen fail for the visitor they exist for.
     *
     * What is still enforced is that the agency is one this route may speak
     * about at all: the lookup keeps Agency's global scopes, so a soft-deleted
     * agency and a shipping agency reached through a host route both answer
     * false. Read-only by construction - every write path stays on
     * managesAgency().
     */
    protected function agencyRosterIsPublic($agencyId): bool
    {
        if (!$agencyId) return false;

        return Agency::whereKey((int) $agencyId)->exists();
    }

    /**
     * Everyone the agency's public-facing screens are for: its managers plus
     * its own hosts. A host reads the agency they belong to and nothing else.
     */
    protected function belongsToAgency($user, $agencyId): bool
    {
        if (!$user || !$agencyId) return false;

        if ((int) $user->agency_id === (int) $agencyId) return true;

        return $this->managesAgency($user, $agencyId);
    }
}
