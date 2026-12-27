<?php

namespace Modules\AgencyApp\Services\Domain;

use Exception;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\UserTargetEarning;
use App\Helpers\UserCommon;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Modules\AgencyApp\Notifications\RefuseAgency;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Illuminate\Support\Facades\Storage;
use App\Exceptions\CValidationException;
use App\Domain\Repositories\UserRepository;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Modules\AgencyApp\Repositories\UserEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyUserJobRepository;
use Modules\AgencyApp\Repositories\AdditionalInfoRepository;
use Modules\PaymentGateways\Repositories\ShippingAgencyRepository;
use Modules\AgencyApp\Repositories\AgencyJoinRequestRepository;
use Modules\AgencyApp\Repositories\UsersJoinedAgencyRepository;
use Modules\AgencyApp\Repositories\LeaveAgencyRequestRepository;
use Modules\AgencyApp\Transformers\AgencyHostResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyCurrentMonthResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyUsersTargetResource;
use Modules\AgencyApp\Transformers\AgencyMonthlyHostResource;

/** a member leaves or is put out of the agency (the agencies split, card 8: moved verbatim out of AgencyService) */
trait AgencyLeaveAndKick
{
    /**
     * The host leaves his agency himself, now (owner 11-16: "leaving is exactly like a transfer"). It used to file a leave request that
     * nothing ever answered: the join row said he had left while he stayed a member. Who may leave is the caller's question
     * (AgencyLeaveSettings::hostMayLeave); the exit itself is the membership's, the same one the owner's and the admin's removal take.
     */
    public function leaveAgency($userId, $agency)
    {
        // one transaction from the first read (Mariam 11-16): the owner rule's lock and the membership's re-read hold together
        DB::transaction(function () use ($userId, $agency): void {
            // the owner of a host agency is a host in it while he owns it (owner 11-14): he cannot leave it, told now
            \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayBeHostIn((int) $userId, 0);
            $user = User::query()->whereKey((int) $userId)->lockForUpdate()->first();
            if (! $user || (int) $user->agency_id !== (int) $agency->id) {
                throw new Exception(__('agencyapp::api.user_must_be_in_agency'));
            }
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 1, (int) $agency->id);
        });

        return true;
    }

    public function kickAgency($auth, $userId)
    {
        // one transaction from the first read (Mariam 11-16), the host read under his lock
        return DB::transaction(fn () => $this->kickAgencyLocked($auth, $userId));
    }

    private function kickAgencyLocked($auth, $userId)
    {
        $user_kicked = $this->userRepository->searchUserById($userId);
        $user_kicked = $user_kicked ? User::query()->whereKey($user_kicked->id)->lockForUpdate()->first() : null;
        if (!$user_kicked) throw new Exception('user not found');
        if ($user_kicked->agency_id != $auth->ownAgency->id || $user_kicked->id == $auth->ownAgency->app_owner_id) throw new Exception(__('agencyapp::api.cannot_remove_user'));
        // the agency owner takes a host out only where the admin chose it (owner 11-16); otherwise the host leaves himself, or the admin takes him out
        if (! \Modules\AgencyApp\Support\AgencyLeaveSettings::ownerMayRemove()) throw new Exception(__('agencyapp::api_responses.owner_cannot_remove_host'));
        // the agency named is the owner's own: a host moved meanwhile to another agency is not taken out of that one (the membership re-reads him)
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user_kicked, 1, (int) $auth->ownAgency->id);
        return true;
    }
}
