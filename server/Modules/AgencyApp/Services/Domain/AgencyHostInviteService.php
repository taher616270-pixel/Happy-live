<?php

namespace Modules\AgencyApp\Services\Domain;

use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Repositories\AgencyHostInviteRepository;
use App\Domain\Repositories\UserRepository;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Exception;

class AgencyHostInviteService
{
    use AuthorizesAgencyAccess;

    public function __construct(
        private readonly AgencyHostInviteRepository $agencyHostInviteRepository,
        private readonly UserRepository $userRepository,
    ) {}


    public function inviteAgency($request)
    {
        $user = $this->get_user($request);
        if (!$user) throw new Exception(__('agencyapp::api.user_not_found'));

        $isOwner = $user->ownAgency && (int) $user->ownAgency->id === (int) $user->agency_id;
        $isOperator = AgencyUserJob::where('user_id', $user->id)
            ->where('agency_id', $user->agency_id)
            ->where('type', 'requestManger')
            ->exists();
        if (!$isOwner && !$isOperator) {
            throw new Exception(__('agencyapp::api_responses.notAdmin'));
        }

        $newHost = $this->userRepository->findById($request->user_id2);


        if ($newHost->agency_id != 0) throw new Exception(__('agencyapp::api.user_already_in_agency'));

        $check = $this->agencyHostInviteRepository->check($user->agency_id, $newHost->id);
        if ($check != null && $check->created_at->addDays(7) > now() && $check->status == 0)  throw new Exception(__('agencyapp::api.invitation_cooldown'));

        $data = [
            'user_invite_id' => $user->id,
            'agency_id' => $user->agency_id,
            'user_id'  => $newHost->id,
            'status' => 0,
        ];
        $this->agencyHostInviteRepository->create($data);
        return true;
    }

    public function hostInvitation()
    {
        $user = $this->get_user(request());
        if (!$user) throw new Exception(__('agencyapp::api.user_not_found'));
        return $this->agencyHostInviteRepository->getByAgencyId($user->agency_id);
    }

    public function inviteAction($request)
    {
        $user = $this->get_user(request());
        if (!$user)   throw new Exception(__('agencyapp::api.user_not_found'));

        $invitation = $this->agencyHostInviteRepository->findOrFail($request->invite_id);

        if ((int) $invitation->user_id !== (int) $user->id || (int) $invitation->status !== 0) {
            throw new Exception(__('agencyapp::api.invitation_invalid'));
        }
        if ($user->agency_id) {
            throw new Exception(__('agencyapp::api.user_already_in_agency'));
        }

        if ($invitation->created_at->addDays(7) < now()) {
            $this->agencyHostInviteRepository->updateStatus($invitation,3);
            throw new Exception(__('agencyapp::api.invitation_expired'));
        }
        // an accepted invitation is a join: it goes through the membership (owner 11-14: the owner of a live host agency is a host in it and
        // in no other, so his acceptance is refused and the invitation stays open; the label follows the roles). The user's row is read again
        // under its lock: a join committed meanwhile is seen, not overwritten.
        DB::transaction(function () use ($user, $invitation, $request) {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->agency_id) {
                throw new Exception(__('agencyapp::api.user_already_in_agency'));
            }
            $this->agencyHostInviteRepository->updateStatus($invitation, $request->status);
            if ($request->status == 1) {
                app(AgencyMembership::class)->changeUserAgency($user, (int) $invitation->agency_id, 1);
                // his history row, as an accepted join request writes it (AgencyService::actionRequestAgency)
                UsersJoinedAgency::create([
                    'user_id' => $user->id,
                    'agency_id' => (int) $invitation->agency_id,
                    'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
                    'join_date' => now(),
                    'status' => 'Joined',
                ]);
            }
        });

        return true;
    }

    /**
     * Same gate as AgencyService::get_user(), in front of writes: inviteAgency()
     * creates an invitation inside the named user's agency and inviteAction()
     * answers invitations in their name. The admin test used to be
     * AdminRepository::findById($request->user()->id), which compared a users.id
     * against admin_users.id - two independent id spaces over the same range.
     */
    public function get_user($request)
    {
        if ($request->user_id) {
            return $this->isAppAdmin($request->user())
                ? $this->userRepository->findById($request->user_id)
                : null;
        }

        return $this->userRepository->findById($request->user()?->id);
    }
}
