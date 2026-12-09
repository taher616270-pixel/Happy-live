<?php

namespace Modules\AgencyApp\Observers;

use Modules\AgencyApp\Entities\AgencyJoinRequest;
use App\Models\User;

class AgencyJoinRequestObserver
{
    /**
     * An accepted request makes its user a member of its agency. A user who is already a member of ANOTHER agency is refused here, whatever
     * path accepts (the agency in the app, the admin's form or its grid switch): an acceptance never moves a member between agencies - that is
     * ChangeUsersAgencyAction's (Youssef 11-12: the admin's form accepted with the old status and moved him). Nothing is written.
     */
    public function updating(AgencyJoinRequest $agencyJoinRequest)
    {
        if ($agencyJoinRequest->status == 1) {
            $user = User::query()->find($agencyJoinRequest->user_id);
            if ($user) {
                if (self::inAnotherAgency($user, (int) $agencyJoinRequest->agency_id)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['user_id' => __('user joined agency before')]);
                }
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agencyJoinRequest->agency_id, 1);

                \App\Support\FeatureCalls::call('milestones.grant', null, $user, 'host');
            }
        }
    }

    /**
     * A request written accepted from the start (the admin's create form offers the status) is refused the same way when its user is a member
     * of another agency (Youssef's review of 1.7.23): nothing is written.
     */
    public function creating(AgencyJoinRequest $agencyJoinRequest)
    {
        if ($agencyJoinRequest->status == 1) {
            $user = User::query()->find($agencyJoinRequest->user_id);
            if ($user && self::inAnotherAgency($user, (int) $agencyJoinRequest->agency_id)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['user_id' => __('user joined agency before')]);
            }
        }
    }

    /**
     * A request any other code writes accepted makes its user a member exactly as an acceptance does (the coordinator, 11-13): never a
     * membership row with no users.agency_id. `creating` has refused it already when the user is in another agency.
     */
    public function created(AgencyJoinRequest $agencyJoinRequest)
    {
        if ($agencyJoinRequest->status == 1) {
            $user = User::query()->find($agencyJoinRequest->user_id);
            if ($user) {
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agencyJoinRequest->agency_id, 1);

                \App\Support\FeatureCalls::call('milestones.grant', null, $user, 'host');
            }
        }
    }

    /** a member of an agency other than `$agencyId` (0 / null is no agency) */
    public static function inAnotherAgency(User $user, int $agencyId): bool
    {
        $current = (int) $user->agency_id;

        return $current !== 0 && $current !== $agencyId;
    }
}
