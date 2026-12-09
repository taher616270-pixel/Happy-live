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

/** an agency written: created, updated, edited, deleted (the agencies split, card 8: moved verbatim out of AgencyService) */
trait AgencyCommands
{
    /**
     * One unit of work, whoever calls it (the API wraps it too): the rule of a host agency's owner reads the user's row under a lock only
     * inside a transaction, so a join elsewhere committing meanwhile is waited for and seen (Adam 11-14), and nothing half written stays.
     */
    public function create($userId, $request)
    {
        return DB::transaction(fn () => $this->createInOneUnit($userId, $request));
    }

    private function createInOneUnit($userId, $request)
    {
        // Asked first on purpose. The pending-request check below used to run
        // first, as findAgencyByOwnerId($userId, 0), and AgencyRepository
        // filters with `if ($status)` -- so the status it was handed, 0, is
        // falsy and the filter never applied. It matched ANY agency the user
        // owns, accepted ones included, and told an owner with a live agency
        // "you already applied and nobody has acted on it", pointing them at a
        // request that does not exist. Putting the accepted case first leaves
        // the pending check as the only reader, so it no longer needs a filter
        // that does not work.
        $checkUserAgency = $this->agencyRepository->findAgencyByOwnerId($userId, 1);
        if ($checkUserAgency) throw new Exception(__('agencyapp::api.already_own_agency'));

        $checkAgency = $this->agencyRepository->findAgencyByOwnerId($userId);
        if ($checkAgency)   throw new Exception(__('agencyapp::api.agency_request_pending'));

        // a host in another agency may not ask for an agency of his own (owner 11-14): refused here, before any file is uploaded, and his
        // membership is not moved
        \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayOwnHostAgency((int) $userId, null);

        if ($request->hasFile('img')) {
            $img = $request->file('img');
            $image = Common::upload('agency', $img);
        }

        $data = [
            'app_owner_id' => $request->user()->id,
            'name' => $request->input('name'),
            'notice' => $request->input('notice'),
            'status' => 0,
            'phone' => $request->input('phone'),
            'img' => $image ?? null,
            'type' => 1,
        ];
        $agency = $this->agencyRepository->create($data);

        // Server-side letter avatar: host agencies always have a real stored image.
        if (empty($agency->img)) {
            $generated = app(\App\Services\LetterAvatarService::class)
                ->generate('agency', $agency->name, $agency->id);
            if ($generated) {
                $agency->update(['img' => $generated]);
            }
        }

        if ($request->hasFile('face_image')) {
            $img = $request->file('face_image');
            $face_image_nationalId = Common::upload('nationalId', $img);
        }
        if ($request->hasFile('back_image')) {
            $img = $request->file('back_image');
            $back_image_nationalId = Common::upload('nationalId', $img);
        }
        $user = $this->userRepository->searchUser($request->user_id);

        if ($request->hasFile('video')) {
            $data        = $request->file('video');
            $video = \App\Services\Media\VideoUpload::store($data);
        }
        $dataInfo = [
            'agency_id' => $agency->id,
            'gmail' => $request->input('email'),
            'status' => 0,
            'face_image_nationalId' =>  $face_image_nationalId ?? '',
            'back_image_nationalId' => $back_image_nationalId ?? '',
            'country' => $request->input('country'),
            'history_app_info' => $request->input('apps'),
            'salary' => $request->input('salary'),
            'host' => $request->input('host'),
            'user_id' => $user->id ?? null,
            'video' => $video ?? null,
            'owner_id' =>  $request->user()->id,
        ];
        $this->additionalInfoRepository->create($dataInfo);
        $agencyWithAdditionalInfo = $this->agencyRepository->findById($agency->id);
        return $agencyWithAdditionalInfo;
    }

    public function update($userId, $agencyId, $request)
    {

        $agency = $this->agencyRepository->findById($agencyId);
        if (!$agency) throw new Exception(__('agencyapp::api_responses.agency'));

        if ($agency->app_owner_id != $userId)  throw new Exception(__('agencyapp::api_responses.agency_app_owner'));

        if ($request->name != null) {
            $agency->name = $request->name;
        }

        if ($request->contents != null) {
            $agency->contents = $request->contents;
        }

        if ($request->get('content') != null) {
            $agency->notice = $request->get('content');
        }

        if ($request->hasFile('img')) {
            if ($agency->img && Storage::exists($agency->img)) {
                Storage::delete($agency->img);
            }

            $img = $request->file('img');
            $image = Common::upload('agency', $img);
            $agency->img = $image;
        }

        $agency->save();

        return $agency;
    }

    public function editAgency($request)
    {
        $user = $this->get_user(request());
        if (!$user)  throw new Exception(__('agencyapp::api.user_not_found'));
        if (!$user->ownAgency)  throw new Exception(__('agencyapp::api.user_has_no_agency'));
        $agency = $this->agencyRepository->findById($user->agency_id);
        $data = [
            'name' => $request->name,
            'notice' => $request->notice,
            'phone' => $request->phone,
        ];
        $this->agencyRepository->update($data, $agency->id);
        return $agency;
    }

    public function destroy($id)
    {
        $data = $this->agencyRepository->findOrFail($id);
        $data->delete();
        return true;
    }
}
