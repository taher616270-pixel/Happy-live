<?php

namespace Modules\AgencyApp\Services;

use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Agencies\HostTermCloser;
use Modules\AgencyApp\Support\Roles\HostAgencyRules;
use Modules\AgencyApp\Support\Roles\UserRoles;

/**
 * The real AgencyMembership: the bodies UserHandling used to carry, moved here unchanged (W6 U2).
 * ALWAYS go through UserHandling / this class when changing agency_id, so the month's salary row is closed.
 */
final class EloquentAgencyMembership implements AgencyMembership
{
    /** $newUserType is not written: users.type_user is a label of the user's roles, written by UserRoles::sync after the move */
    public function changeUserAgency(User &$user, ?int $newAgencyId, ?int $newUserType = null): void
    {
        // the owner of a live host agency stays a host in it (owner 11-14): no move takes him out of it
        HostAgencyRules::assertMayBeHostIn((int) $user->id, (int) $newAgencyId);

        // Close salary records from old agency if user had one. Leaving is a transfer (owner 11-16): moved to another agency or to none,
        // the agency he leaves keeps what it was paid, and his progress of the window goes with him to the agency he joins next.
        if ($user->agency_id != 0 && $user->agency_id != null) {
            HostTermCloser::finishThisMonthsEarnings($user, $user->agency_id, (int) $newAgencyId !== (int) $user->agency_id
                ? \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_TRANSFERRED
                : \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_AGENCY_CHANGE);
        }

        $user->agency_id = $newAgencyId ?? 0;
        $user->save();
        UserRoles::syncModel($user);
    }

    public function kickUserFromAgency(User &$user, int|bool $isApp = 0, int|string|null $agencyId = null): void
    {
        // resetUserAgencyData() zeroes $user->agency_id, so the agency is
        // resolved once, up front; anything read from the user after the reset
        // would name agency 0.
        $agencyId = $agencyId ?? $user->agency_id;

        // a host taken out - by himself, by the agency owner or by the platform admin - leaves as a transferred host does (owner 11-16):
        // the agency is settled for what he reached there, and his progress of the window goes with him to the agency he joins next.
        // One transaction of its own, whoever calls (Mariam 11-16: the panel's three callers locked the user outside any transaction), and
        // the user read again under his lock: a host moved meanwhile to another agency is not taken out of THAT one (the caller's copy is stale).
        DB::transaction(function () use (&$user, $isApp, $agencyId): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($locked === null || (int) $locked->agency_id <= 0 || (int) $locked->agency_id !== (int) $agencyId) {
                throw new \Modules\AgencyApp\Support\Roles\AgencyMembershipRefused(__('agencyapp::api.user_must_be_in_agency'));
            }
            $user = $locked;
            $this->detachUserFromAgency($user, $isApp, $agencyId, \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_TRANSFERRED);
        });
        $this->forgetAgencyCache($agencyId);
    }

    public function kickOfAllUsersFromAgency(object $agency): void
    {
        $agencyId = $agency->id;

        $users = User::where('agency_id', $agencyId)
            ->get();

        if ($users->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($users, $agencyId) {

            foreach ($users as $user) {
                $this->detachUserFromAgency($user, 0, $agencyId);
            }

            DB::table('agency_target_earnings')->where('agency_id', $agencyId)->delete();
        });

        $this->forgetAgencyCache($agencyId);
    }

    public function isOwnerOfAgency(User $user): bool
    {
        return \Modules\AgencyApp\Entities\Agency::query()->where('owner_id', $user->id)->orWhere('app_owner_id', $user->id)->exists();
    }

    private function detachUserFromAgency(User &$user, $isApp, $agencyId, string $closedBy = \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_AGENCY_CHANGE): void
    {
        // the owner of the live host agency he is in is not taken out of it (owner 11-14); an agency already deleted has no owner here
        HostAgencyRules::assertMayBeHostIn((int) $user->id, 0);
        HostTermCloser::finishThisMonthsEarnings($user, $agencyId, $closedBy);
        HostTermCloser::closeGiftLogsAndJobs($user, $agencyId);
        $this->updateUserJoinedAgency($user, $isApp, $agencyId);
        $this->resetUserAgencyData($user);
    }

    private function forgetAgencyCache($agencyId): void
    {
        if (!$agencyId) {
            return;
        }
        clearAgencyCache($agencyId);
        Cache::forget('agency_' . $agencyId . '_v2');
    }

    private function resetUserAgencyData(User &$user)
    {
        // total_diamond_received is a lifetime, ever-increasing counter — it must
        // never be decremented for an agency-related reason (owner decision: no
        // diamond/coin is ever taken from a user for leaving/being kicked from
        // an agency). monthly_diamond_received is left untouched too: it is now
        // tracked per agency_id (see monthly_diamond_receives), so the old
        // agency's row simply stops growing — no reset needed or wanted.
        $user->is_host = \Modules\AgencyApp\Support\UserHostType::REGULAR;
        $user->agency_id = 0;
        $user->monthly_days = 0;
        $user->save();
        UserRoles::syncModel($user);
        \App\Support\FeatureCalls::call('milestones.revoke', null, $user, 'host');
    }

    private function updateUserJoinedAgency(User $user, $isApp, $agencyId)
    {
        $joined = UsersJoinedAgency::where([
            'user_id' => $user->id,
            'agency_id' => $agencyId,
            'type' => 2,
        ])->whereNull('leave_date')->first();

        if (!$joined) return;

        $joined->leave_date = now();
        $joined->status = 'kick off';
        if ($isApp) {
            $joined->kicked_by_app = auth()->id();
        } else {
            $joined->kicked_by_admin = auth()->id();
        }
        $joined->save();
    }
}
