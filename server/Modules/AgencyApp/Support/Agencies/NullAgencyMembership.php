<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support\Agencies;

use App\Models\User;

/**
 * A base without the agencies feature. Behaviour that differs from the real one, on purpose:
 *  - changeUserAgency only moves the user's own columns (agency_id, type_user): there are no target rows, gift rows, jobs or
 *    history to close;
 *  - kickUserFromAgency / kickOfAllUsersFromAgency only reset the user's own agency columns (is_host, agency_id, type_user,
 *    monthly_days), the part that lives on the users table. The lifetime diamond counters are never touched;
 *  - nobody owns an agency.
 */
final class NullAgencyMembership implements AgencyMembership
{
    public function changeUserAgency(User &$user, ?int $newAgencyId, ?int $newUserType = null): void
    {
        $user->agency_id = $newAgencyId ?? 0;

        if ($newUserType !== null) {
            $user->type_user = $newUserType;
        }

        $user->save();
    }

    public function kickUserFromAgency(User &$user, int|bool $isApp = 0, int|string|null $agencyId = null): void
    {
        $this->reset($user);
    }

    public function kickOfAllUsersFromAgency(object $agency): void
    {
        User::where('agency_id', $agency->id)->get()->each(function (User $user): void {
            $this->reset($user);
        });
    }

    public function isOwnerOfAgency(User $user): bool
    {
        return false;
    }

    private function reset(User $user): void
    {
        $user->is_host = \Modules\AgencyApp\Support\UserHostType::REGULAR;
        $user->agency_id = 0;
        $user->type_user = \Modules\AgencyApp\Support\UserHostType::REGULAR;
        $user->monthly_days = 0;
        $user->save();
    }
}
