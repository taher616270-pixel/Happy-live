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

/** the requests to join an agency and to open one, and their answers (the agencies split, card 8: moved verbatim out of AgencyService) */
trait AgencyJoinRequests
{
    public function joinAgency($user, $request)
    {
        $agencyId = $request->agency_id;
        $agency = $this->agencyRepository->findById($agencyId);
        if (!$agency) throw new Exception(__('agencyapp::api_responses.agency'));
        if ($agency->status == 0) throw new \Exception(__('agencyapp::api_responses.agencyDown'));
        if ($agency->type == 2) throw new \Exception(__('agencyapp::api_responses.shippingAgency'));
        // the owner of a host agency is a host in his own and asks to join no other (owner 11-14): told now, not when someone accepts
        \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayBeHostIn((int) $user->id, (int) $agency->id);

        // users.agency_id being non-zero does not mean the user is actually
        // under a live agency: an agency the user used to belong to/own can
        // be left ownerless (app_owner_id = NULL) without ever clearing every
        // member's agency_id, and historically-deleted agencies never had it
        // cleared at all. Check the agency itself still exists (regardless of
        // host/shipping type — both share this table) instead of trusting a
        // stale foreign key.
        // users.agency_id being non-zero does not mean the user is actually
        // under a live agency: an agency the user used to belong to/own can
        // be left ownerless (app_owner_id = NULL) without ever clearing every
        // member's agency_id, and historically-deleted agencies never had it
        // cleared at all. Check the agency itself still exists (regardless of
        // host/shipping type — both share this table) instead of trusting a
        // stale foreign key.
        $joined = $user->agency_id;
        if ($joined && Agency::withoutGlobalScope(\Modules\AgencyApp\Entities\Scopes\HostAgencyScope::class)->whereKey($joined)->exists()) {
            throw new \Exception(__('agencyapp::api_responses.you_are_already_under_agency'));
        }
        // طلب انضمام pending واحد فقط لأي وكالة، مع مهلة 24 ساعة. (كان countByAgency
        // على الوكالة الواحدة فقط، فقدر المستخدم يقدّم لوكالتين معًا في نفس الوقت.)
        $pending = AgencyJoinRequest::where('user_id', $user->id)
            ->where('status', 0)
            ->latest('created_at')
            ->first();
        if ($pending) {
            if ((int) $pending->agency_id === (int) $agencyId) {
                throw new \Exception(__('agencyapp::api_responses.you_already_send_request_to_this_agency'));
            }
            $hoursPassed = Carbon::parse($pending->created_at)->diffInHours(now());
            if ($hoursPassed < 24) {
                throw new \Exception(__('agencyapp::api_responses.pending_request_wait', ['hours' => 24 - $hoursPassed]));
            }
            // مضى 24 ساعة بلا قبول → الطلبات القديمة منتهية، ألغِها واسمح بالجديد.
            AgencyJoinRequest::where('user_id', $user->id)->where('status', 0)->update(['status' => 2]);
        }

        $data = [
            'user_id' => $user->id,
            'agency_id' => $agencyId,
            'whatsapp' => $request->whatsapp,

        ];
        $this->agencyJoinRequestRepository->create($data);

        $requests = $this->agencyJoinRequestRepository->getByUser($user->id);
        app(\Modules\AgencyApp\Services\AgencyNotifier::class)->agencyJoinRequest($agency, $user);

        return $requests;
    }

    public function showRequests($userId)
    {
        $admin = $this->agencyUserJobRepository->findByUserId($userId);
        if ($admin) {
            $agency = $this->agencyRepository->findById($admin->agency_id);
        } else {
            $agency = $this->agencyRepository->findAgencyByOwnerId($userId);
        }
        if (!$agency) throw new Exception('u_not_have_agncy');
        $requestList = $this->agencyJoinRequestRepository->getByAgencyId($agency->id);

        return $requestList;
    }

    public function requestAction($owner, $request)
    {
        $accept    = $request->accept;
        $user = $this->userRepository->findById($request->user_id);
        if (!$user) throw new Exception('user not found');

        $admin = $this->agencyUserJobRepository->findByUserId($owner->id);
        if ($admin) {
            $agency = $this->agencyRepository->findById($admin->agency_id);
        } else {
            $agency = $this->agencyRepository->findByOwner($owner->id);
        }
        if (!$agency) throw new Exception('u_not_owner_agncy');
        if ($agency->type == 2) throw new \Exception(__('agencyapp::api_responses.shippingAgency'));

        if ($user->agency_id) throw new Exception(__('user joined agency before'));

        $action = $this->agencyJoinRequestRepository->findRequest($user->id, $agency->id);

        if (!$action) throw new Exception('Request not found');

        if ($accept === 0 || $accept === false) {
            $action->status = 2;
            $action->save();
            app(\Modules\AgencyApp\Services\AgencyNotifier::class)->rejectAgency($agency, $user);
        } elseif ($accept === 1 || $accept === true) {
            $action->status = 1;
            $action->save();
            // Centralized method: user has no prior agency (guarded above), so
            // this only assigns agency_id/type_user — never resets diamonds.
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agency->id, 1);
            app(\Modules\AgencyApp\Services\AgencyUsers::class)->updateTypeUser($user);
            // $checkAgencyUser = $this->usersJoinedAgencyRepository->exist($user->id, $agency->id);
            // if (!$checkAgencyUser) {
            $joinAgencyData = [
                'user_id' =>  $user->id,
                'agency_id' => $agency->id,
                'type' => 2,
                'join_date' => now(),
                'status' => 'Joined'
            ];
            $this->usersJoinedAgencyRepository->create($joinAgencyData);
            // }
            // add vip to user
            // UserCommon::userVip($user,'request-action-agency');
            app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptAgencyApp($agency, $user);
            \App\Support\FeatureCalls::call('milestones.grant', null, $user, 'host');
        }
        return true;
    }

    public function userHandlingRequest($userId, $agencyId, $type = null)
    {
        $operator = $this->userRepository->findById($userId);
        if (!$operator) {
            throw new CValidationException(__('User not found'));
        }
        if ($agencyId != $operator->agency_id) throw new CValidationException(__('agencyapp::api.user_must_be_in_agency'));

        if (!empty($type) && $type == 'remove') {
            $this->agencyUserJobRepository->deleteAdmin($operator->id, $agencyId);
            $tokens_notfacion[] = $operator->notification_id;
            $title = $operator->name;
            $body = __('agencyapp::api.removed_from_agency_supervisors');
            $type = $message->type ?? 'text';
            \Modules\AgencyApp\Services\AgencyAdminNotifications::removed($agencyId, $operator);
            return __('agencyapp::api.user_removed_successfully');
        }

        if ($this->agencyUserJobRepository->exists($userId, $agencyId)) {
            throw new CValidationException(__('This user already has an agency job requested!'));
        }

        $data = [
            'agency_id' => $agencyId,
            'user_id' => $operator->id,
            'type' => "requestManger",
        ];
        $this->agencyUserJobRepository->create($data);
        \Modules\AgencyApp\Services\AgencyAdminNotifications::added($agencyId, $operator);

        return __('agencyapp::api.user_added_successfully');
    }

    public function actionRequestAgency($request)
    {
        // Was AdminRepository::findById($request->user()->id): a users.id looked
        // up as admin_users.id. Any user whose id happened to equal an admin row
        // id decided agency applications - and status != 1 SOFT-DELETES the
        // agency and cascades through AgencyObserver::deleted().
        if (!$this->isAppAdmin($request->user())) {
            throw new Exception(__('agencyapp::api_responses.notAdmin'));
        }

        $agency = $this->agencyRepository->findById($request->agency_id);
        if (!$agency)  throw new Exception('agency not found');
        $user = $this->userRepository->findById($agency->app_owner_id);
        // ?-> because an agency reached by id alone need not carry a request
        // row, and reading ->gmail off null answered the admin with a 500.
        $gmail = $agency->additionalInfo?->gmail;

        if ($request->status != 1) {
            // The refusal used to mail the applicant BEFORE deleting the
            // agency, so an unreachable SMTP host threw between the two and the
            // agency was never deleted at all: the applicant kept a pending
            // request, the admin was told the refusal had failed, and every
            // retry met the same dead mailer. Refuse first, tell afterwards.
            DB::transaction(function () use ($agency) {
                // delete() writes deleted_at and THEN fires
                // AgencyObserver::deleted(), which drops the agency's join
                // requests, detaches the owner and kicks every member. Without
                // this transaction the soft-delete is already committed when
                // that cascade fails, leaving members sitting inside an agency
                // that no longer exists.
                $agency->delete();
            });

            $this->announceAgencyDecision(
                $agency->id,
                $gmail,
                new RefuseAgency(),
                fn () => app(\Modules\AgencyApp\Services\AgencyNotifier::class)->refuseRequestAgency($user),
            );

            return true;
        }

        DB::transaction(function () use ($agency, $user, $request) {
            $this->agencyRepository->updateStatus($agency, $request->status);

            $additionalInfo = $this->additionalInfoRepository->findByAgencyId($agency->id);
            $additionalInfo->status = $request->status;
            $additionalInfo->save();

            if ($agency->Host_agency == 1) {
                // Centralized method: never resets diamonds.
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agency->id, 2);
                $user->is_host = 1;
                $user->save();
            }

            ///  \App\Services\MiscHelperService::createUserAdmin($agency->app_owner_id);
            // This used to sit BEHIND the acceptance mail, so a mailer failure
            // committed the accepted agency, the request row and the host flag
            // and then skipped the membership write -- an accepted owner who is
            // not a member of their own agency. Nothing about accepting is
            // optional, so all of it is one unit.
            if (!$this->usersJoinedAgencyRepository->exist($user->id, $agency->id)) {
                $this->usersJoinedAgencyRepository->create([
                    'user_id' => $user->id,
                    'agency_id' => $agency->id,
                    'type' => 1,
                    'join_date' => now(),
                ]);
            }
        });

        $this->announceAgencyDecision(
            $agency->id,
            $gmail,
            new AcceptAgency(),
            fn () => app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency($user),
        );

        return true;
    }

    /**
     * Tell everyone about a decision that is already committed.
     *
     * Both halves used to run inside the write sequence. AcceptAgency and
     * RefuseAgency import ShouldQueue but do not implement it, so ->notify()
     * hands them straight to the mail channel: a dead SMTP host, a broken blade
     * or a null recipient travelled out of the service, past
     * AgencyAppController's catch(Exception), and answered the admin 407 for a
     * decision that had already been written -- the same shape b368334 fixed on
     * the way in.
     *
     * SendQueuedNotifications is exactly the job Laravel dispatches for a
     * notification that IS queued, so putting it on 'notification' -- the queue
     * the shipped worker consumes (docker/jobs-supervisor.conf:28) -- takes
     * SMTP off the response path without changing what the applicant receives,
     * and keeps working unchanged if these notifications later become
     * ShouldQueue themselves.
     *
     * Both catches are Throwable rather than one class for the reason the
     * method exists at all: nothing in the notification path gets to decide the
     * outcome of the decision it is reporting.
     */
    private function announceAgencyDecision(
        int $agencyId,
        ?string $gmail,
        \Illuminate\Notifications\Notification $mail,
        \Closure $inApp
    ): void {
        if ($gmail) {
            try {
                Bus::dispatch(
                    (new SendQueuedNotifications(Notification::route('mail', $gmail), $mail, ['mail']))
                        ->onQueue('notification')
                );
            } catch (\Throwable $e) {
                Log::error('agency decision mail could not be queued', [
                    'agency_id' => $agencyId,
                    'notification' => $mail::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        try {
            $inApp();
        } catch (\Throwable $e) {
            Log::error('agency decision in-app notification failed', [
                'agency_id' => $agencyId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function allRequest()
    {
        return $this->agencyRepository->getByAdditionalInfo();
    }

    public function handlingRequest($agencyId, $userId)
    {
        $operator = $this->userRepository->findById($userId);

        if ($agencyId != $operator->agency_id) throw new Exception(__('agencyapp::api.user_must_be_in_agency'));
        $data = [
            'agency_id' => $agencyId,
            'user_id' => $operator->id,
            'type' => "requestManger",
        ];
        $this->agencyUserJobRepository->create($data);
        return true;
    }
}
