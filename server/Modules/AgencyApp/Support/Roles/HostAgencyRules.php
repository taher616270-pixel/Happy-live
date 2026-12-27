<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Roles;

/**
 * The two rules between a host agency and its owner's membership (owner 11-14: "he is a host in it, compulsory; and if he is a host in any
 * other agency he cannot create an agency at all"):
 *  - the owner of a live host agency is a host in it: no door takes him out of it or into another while he owns it;
 *  - a user who is a host in an agency may not own another one: creating an agency for him, or making him an agency's owner, is refused,
 *    with no move of his membership.
 * Both read the user's row and the agencies he owns with locking reads inside a transaction (UserRoles::forIds locked: users first, the
 * order of the family): the row stays held, and an ownership or a join another connection commits meanwhile is waited for and seen, not
 * missed by an older snapshot (Adam 11-14, the race of a new agency and a join elsewhere).
 */
final class HostAgencyRules
{
    /** refused unless the user may be a host in that agency now (0: in none) */
    public static function assertMayBeHostIn(int $userId, int $agencyId): void
    {
        if ($userId <= 0) {
            return;
        }
        $owned = self::read($userId)->hostAgencyId;
        if ($owned > 0 && $owned !== max(0, $agencyId)) {
            throw new AgencyMembershipRefused(__('agencyapp::api.owner_stays_host_in_his_agency'));
        }
    }

    /** refused when the user is a host in an agency other than this one (null: an agency not written yet) */
    public static function assertMayOwnHostAgency(int $userId, ?int $agencyId): void
    {
        if ($userId <= 0) {
            return;
        }
        $in = self::read($userId)->agencyId;
        if ($in > 0 && $in !== (int) $agencyId) {
            throw new AgencyMembershipRefused(__('agencyapp::api.host_in_another_agency_cannot_own'));
        }
    }

    private static function read(int $userId): UserRoles
    {
        return UserRoles::forIds([$userId], true)[$userId] ?? UserRoles::of($userId);
    }
}
