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

class AgencyService
{
    // the agencies split: this class's parts are traits of it (same state, same instance), each in its own file
    use AgencyCommands;
    use AgencyJoinRequests;
    use AgencyLeaveAndKick;
    use AgencyHostReports;
    use AgencyReads;

    /**
     * isAppAdmin() replaces four hand-rolled admin lookups that read
     * AdminRepository::findById($user->id) - a users.id looked up as
     * admin_users.id. See the trait for why the two id spaces must never be
     * compared and why the bridge is admin_users.app_id.
     */
    use AuthorizesAgencyAccess;

    public function __construct(
        private readonly AgencyRepository $agencyRepository,
        private readonly ShippingAgencyRepository $shippingAgencyRepository,
        private readonly AgencyJoinRequestRepository $agencyJoinRequestRepository,
        private readonly AgencyUserJobRepository $agencyUserJobRepository,
        private readonly UserRepository $userRepository,
        private readonly AgencyEarningsRepository $agencySalaryRepository,
        private readonly UserEarningsRepository $userSalaryRepository,
        private readonly AdditionalInfoRepository $additionalInfoRepository,
        private readonly GiftLedger $gifts,
        private readonly LeaveAgencyRequestRepository $leaveAgencyRequestRepository,
        private readonly UsersJoinedAgencyRepository $usersJoinedAgencyRepository,

    ) {}

}
