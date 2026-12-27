<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Roles;

use App\Models\User;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;

/**
 * The port `agencies.release_member`: another feature lets a user go from one of its seats (the BD's, a country's or a region's account
 * vacated or given to someone else) and used to write `agency_id = 0, type_user = 0` on his row itself, with no rule and no month closed.
 * Through here he leaves his agency the way every leave goes (the membership: his month's row closed, his gift rows and job finished,
 * his history row stamped, his label written). The owner of a live host agency stays a host in it (owner 11-14, HostAgencyRules): the
 * seat is still vacated, only his membership is not touched. Whatever happens, his label follows his roles (the seat's flag the caller
 * cleared may have been one of them).
 */
final class ReleaseMember
{
    /** @return bool whether he was taken out of an agency */
    public static function release(int $userId): bool
    {
        $roles = UserRoles::forIds([$userId], true)[$userId] ?? null;
        if ($roles === null) {
            return false;
        }
        if (! $roles->host() || $roles->hostAgencyOwner()) {
            UserRoles::sync([$userId]);

            return false;
        }
        $user = User::query()->findOrFail($userId);
        app(AgencyMembership::class)->kickUserFromAgency($user, 0, $roles->agencyId);

        return true;
    }
}
