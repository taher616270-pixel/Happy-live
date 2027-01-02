<?php

namespace Modules\Family\Services;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Support\Facades\DB;
use App\Domain\Repositories\UserRepository;
use Modules\Family\Repositories\FamilyRepository;
use Modules\Family\Http\Resources\V2\FamilyResource;
use Modules\Family\Repositories\FamilyRankRepository;
use Modules\Family\Repositories\FamilyUserRepository;
use Modules\Family\Support\FamilyUserReads;

class FamilyService
{

    public function __construct(
        private readonly FamilyRepository $familyRepository,
        private readonly FamilyUserRepository $familyUserRepository,
        private readonly UserRepository $userRepository,
        private readonly FamilyRankRepository $familyRankRepository
    ) {}


    public function getWithSearch($search = null): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $data = $this->familyRepository->getWithSearch($search);
        return FamilyResource::collection($data);
    }

    public function show($id)
    {
        return $this->familyRepository->findById($id);
    }

    public function create(User $user, $request, $price)
    {
        $family = $this->familyRepository->findByUserId($user->id);
        if ($family) throw new \Exception('already have family');

        $img = null;
        if ($request->hasFile('image'))  $img = Common::upload('families', $request->file('image'));


        // One transaction: without it a failure in between leaves a family whose user_id is this user, so "already
        // have family" is answered for ever, while the user is not in it.
        //
        // LOCK ORDER: the buyer's users row FIRST (the charge), then families, then family_user, then users again for
        // family_id, the same row, already held. Every money transaction here takes users first.
        //
        // The ledger's "before" comes back from decrementCoinsById, not from $user->coin_balance: that attribute was
        // read at the top of the request, and a gift or a purchase may have committed since. The charge reads the row
        // back after taking the price, so before = after + price.
        $logAmount = -abs($price);

        $familyData = [
            'name' => $request->name,
            'introduce' => $request->introduce,
            'notice' =>  $request->notice,
            'user_id' => $user->id,
            'num' => 20,
            'image' =>  $img ?: '',
            'country_id' => $user->country_id,
        ];

        $family = DB::transaction(function () use ($user, $request, $price, $familyData, $logAmount) {
            // One family per user, decided under the buyer's users row. The check at the top of this method is only an early
            // refusal before the upload: two concurrent POSTs both pass it, both charge, both insert. This lock serialises them and
            // the second reads the first one's committed family and stops BEFORE the charge. No unique key on families.user_id:
            // a server that already holds the duplicates this race made would fail the migration.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
            if ($this->familyRepository->findByUserId($user->id)) throw new \Exception('already have family');

            $balanceAfter = $this->userRepository->decrementCoinsById($user->id, $price);

            UserCoinLogHelper::logByType(
                $user->id,
                $logAmount,
                $balanceAfter + $price,
                UserCoinLogType::FAMILY,
                $request->name
            );

            $family = $this->familyRepository->create($familyData);

            $familyUserData = [
                'user_id' => $user->id,
                'family_id' => $family->id,
                'user_type' => 2,
                'status' => 1,
            ];
            $this->familyUserRepository->create($familyUserData);

            $user->update(['family_id' => $family->id]);
            \App\Support\FeatureCalls::call('milestones.grant', null, $user, 'family-owner');

            return $family;
        }, attempts: 3);

        // Server-side letter avatar: families always have a real stored image.
        //
        // Out of the transaction: generate() renders a PNG and writes it to the public disk, which has no business
        // holding the buyer's users row, and it needs $family->id. An avatar that fails leaves a paid-for family with
        // a blank image, which is cosmetic; inside the transaction it could lose the payment.
        if (empty($family->image)) {
            $generated = app(\App\Services\LetterAvatarService::class)
                ->generate('families', $family->name, $family->id);
            if ($generated) {
                $family->update(['image' => $generated]);
            }
        }

        return $family;
    }

    public function ranking($time)
    {

        switch ($time) {
            case 'today':
                $query = ['day' => now()->day, 'month' => now()->month, 'year' => now()->year,];
                break;
            case 'month':
                $query = ['month' => now()->month, 'year' => now()->year,];
                break;
            case 'week':
                $query = ['created_at' => [today()->startOfWeek(\Carbon\Carbon::SUNDAY), today()->endOfWeek(\Carbon\Carbon::SATURDAY)]];
                break;
            default:
                throw new \Exception('time not define');
        }
        if ($time == 'today' || $time == 'month') {
            $rank = $this->familyRankRepository->ranking(condition: $query, paginate: 10);
        } else {
            $rank = $this->familyRankRepository->ranking(whereBetween: $query, paginate: 10);
        }

        $this->stampFamilyRanks($rank, $rank->firstItem() ?? 1);

        return $rank;
    }
    /**
     * Position, own-family flag, and the one gap allowed out, stamped in place.
     *
     * A family's total is money: it goes to that family's own members only, so FamilyRankResource emits the score
     * only for the row the requester belongs to. The gap follows the same single-row rule.
     *
     * On page 2 and beyond the first row has no predecessor in hand, so its gap is null rather than a second query
     * per request for a number that only matters to one family.
     */
    private function stampFamilyRanks(iterable $rows, int $startRank): void
    {
        $viewerFamilyId = request()->user()?->family_id;
        $viewerFamilyId = $viewerFamilyId === null ? null : (int) $viewerFamilyId;

        $rank = $startRank;
        $previous = null;

        foreach ($rows as $row) {
            $row->rank_position = $rank++;
            $row->is_me = $viewerFamilyId !== null && (int) $row->family_id === $viewerFamilyId;

            // Every family, not just the reader's: the step to the family
            // directly above is what the board is read for. +1 because
            // matching them is not passing them.
            $row->gap_to_above = $previous === null
                ? null
                : (int) ceil(max(0.0, (float) $previous->coins - (float) $row->coins) + 1);

            $previous = $row;
        }
    }

    public function update($userId, $request, $familyId)
    {
        $family = $this->familyRepository->findById($familyId);
        if (!$family) throw new \Exception('not found');
        $is_admin = $this->familyUserRepository->checkIsAdmin($familyId, $userId);
        if (($userId != $family->user_id) && !$is_admin) throw new \Exception('not allowed');
        if ($request->name) {
            $family->name = $request->name;
        }
        if ($request->introduce) {
            $family->introduce = $request->introduce;
        }
        if ($request->notice) {
            $family->notice = $request->notice;
        }
        if ($request->hasFile('image')) {
            $family->image = Common::upload('families', $request->file('image'));
        }
        $family->save();
        return $family;
    }

    public function join($user, $familyId)
    {

        $family = $this->familyRepository->findById($familyId);


        $familyUser = $this->familyRepository->findByUserId($user->id);

        if ($familyUser)  throw new \Exception(__('already have one'));
        // a member of one family does not ask another: two accepted rows would put them in both
        if ($this->familyUserRepository->isMemberOfAny($user->id)) throw new \Exception(__('already have one'));
        if (!$family)   throw new \Exception(__('family not found'));

        if ($family->id == $user->family_id) throw new \Exception(__('already joined'));

        if ($family->members_num >= $family->num) throw new \Exception(__('family is full members'));
        $UserFamilyMember = $this->familyUserRepository->checkFamilyMember($user->id, $familyId);
        if ($UserFamilyMember) {
            $user->family_id = $family->id;
            $user->save();
            throw new \Exception(__('already joined'));
        }
        $userSentRequest = $this->familyUserRepository->checkSendJoinRequest($user->id, $familyId);
        if ($userSentRequest)  throw new \Exception(__('you_alredy_have_sent'));


        $data = [
            'user_id' => $user->id,
            'family_id' => $family->id,
            'user_type' => 0,
            'status' => 0,
        ];
        $this->familyUserRepository->create($data);
        return $family;
    }

    /** The refusals of a delete, answered before any transaction is opened (nothing to roll back). */
    public function assertCanDelete($user, $familyId)
    {
        $family = $this->familyRepository->findById($familyId);
        if (!$family) throw new \Exception('not found');
        if ($user->id != $family->user_id) throw new \Exception('not allowed');
        return $family;
    }

    public function delete($user, $familyId)
    {
        $family = $this->assertCanDelete($user, $familyId);
        // The family row first, like an accept: a delete that took the member rows first would deadlock with an accept holding the row and
        // waiting for the others. The owner is read again under the lock (a plain read was made before the controller's transaction).
        $family = Family::query()->lockForUpdate()->find($familyId);
        if (!$family) throw new \Exception('not found');
        if ($user->id != $family->user_id) throw new \Exception('not allowed');
        $memberIds = $this->familyUserRepository->acceptedUserIdsBut($familyId, (int) $family->user_id);
        $this->familyUserRepository->delete($familyId);
        $user->update(['family_id' => null]);
        User::query()->where('family_id', $familyId)->update(['family_id' => null]);
        $family->delete();
        return [$family, $memberIds];
    }

    public function removeUserFromFamily($userId, $familyId, $authId)
    {
        $family = $this->familyRepository->findById($familyId);
        $user = $this->userRepository->findById($userId);
        if (!$family || !$user) throw new \Exception('not found');
        if ($authId == $userId) throw new \Exception('try to remove your self');

        // The owner removes anyone but themself, an admin removes ordinary
        // members only, an ordinary member removes nobody. The role checked is
        // the CALLER's; the target must be an accepted member of this family.
        $actorRole = (int) $family->user_id === (int) $authId
            ? 2
            : $this->familyUserRepository->roleOf($family->id, $authId);
        $targetRole = $this->familyUserRepository->roleOf($family->id, $userId);

        if ($targetRole === null) throw new \Exception('not found');
        $allowed = ($actorRole === 2 && $targetRole !== 2)
            || ($actorRole === 1 && $targetRole === 0);
        if (!$allowed) throw new \Exception('not allowed');

        $this->userRepository->update(['family_id' => null], $user->id);
        $this->familyUserRepository->deleteUserFromFamily($userId, $family->id);

        return [$family, $user];
    }

    public function requestList($userId)
    {
        $family = $this->familyRepository->findByUserId($userId);
        if (!$family) {
            $userFamily = $this->familyUserRepository->admin($userId);

            if ($userFamily) {
                $family = $this->familyRepository->findById($userFamily->family_id);
            }
        }
        if (!$family) throw new \Exception('not found');

        return $this->familyUserRepository->requestUsersList($userId, $family->id);
    }

    public function actionRequest($request, $auth)
    {
        $requestUser = $this->familyUserRepository->findById($request->req_id);

        if (!$requestUser) throw new \Exception('not found');
        $user = $this->userRepository->findById($requestUser->user_id);
        if ($request->status == 1) {
            $other = $this->familyUserRepository->findByUserId($requestUser->user_id);
            if (!$user) throw new \Exception('user not found');
            if ($other && $user->family_id != null)  throw new \Exception('user already joined to other family');

            $familyUser = $this->familyRepository->findByUserId($requestUser->user_id);
            if ($familyUser)  throw new \Exception(__('already have one'));
        // a member of one family does not ask another: two accepted rows would put them in both
        if ($this->familyUserRepository->isMemberOfAny($user->id)) throw new \Exception(__('already have one'));

            // Who may decide is answered with plain reads BEFORE any lock: a caller who is neither the owner nor an
            // admin of the family the request belongs to is refused here and takes no row. The same check is repeated
            // under the family lock below, because the role can change in between.
            $asked = $this->familyRepository->findById($requestUser->family_id);
            if (!$asked) throw new \Exception(__('not found'));
            if ((int) $asked->user_id !== (int) $auth->id && !$this->familyUserRepository->checkIsAdmin($asked->id, $auth->id)) {
                throw new \Exception(__('You do not have permission to take action'));
            }

            // The controller opens its transaction before the reads above, and under REPEATABLE READ its snapshot is taken at the first of
            // them: a plain read after a lock still sees the rows as they were then. So everything decided below is read with
            // FOR UPDATE (a locking read sees what is committed now): the applicant's users row first (the order every money transaction
            // takes: users before families), then the family row, THEN the request row and the seats (the seat count
            // locks every row of the family, pending requests included: a worker that held its own request row while waiting for the family row
            // would deadlock with the one counting). One accept per applicant comes from the request row that must still be pending (the first
            // accept deletes his other requests) and from his accepted rows read with a lock, not from the users row.
            $family = DB::transaction(function () use ($requestUser, $request, $auth, $user) {
                DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
                $family = Family::query()->lockForUpdate()->find($requestUser->family_id);
                if (!$family) throw new \Exception(__('not found'));
                $pending = FamilyUser::query()->lockForUpdate()->find($requestUser->id);
                if (!$pending || (int) $pending->status !== 0) throw new \Exception('not found');
                if ($this->familyUserRepository->lockedAcceptedRowsOf($user->id) > 0) throw new \Exception(__('already have one'));
                if ($this->familyUserRepository->lockedMembersNum($family->id) >= $family->num) throw new \Exception(__('family is full members'));
                $admin = $this->familyUserRepository->checkIsAdminLocked($family->id, $auth->id);
                if ($family->user_id != $auth->id  && !$admin) throw new \Exception(__('You do not have permission to take action'));

                $this->familyUserRepository->update(['status' => $request->status], $requestUser->id);

                $this->userRepository->update(['family_id' => $family->id], $user->id);
                $this->familyUserRepository->deleteOldRequest($requestUser->user_id, $requestUser->id);

                return $family;
            });

            if ($user && ($request->status == 1))  FamilyNotifications::acceptUserFamily($family, $user);
        } elseif ($request->status == 2) {
            // Refusing is the same decision as accepting: only the owner or an
            // admin of the family the request belongs to, and only a pending row.
            $family = $this->familyRepository->findById($requestUser->family_id);
            if (!$family) throw new \Exception(__('not found'));
            $isOwner = (int) $family->user_id === (int) $auth->id;
            if (!$isOwner && !$this->familyUserRepository->checkIsAdmin($family->id, $auth->id)) {
                throw new \Exception(__('You do not have permission to take action'));
            }
            if ((int) $requestUser->status !== 0) throw new \Exception('not found');

            $this->familyUserRepository->deleteRefusedRequest($requestUser->id);
            FamilyNotifications::refuseUserFamily($family, $user);
        }

        return $user;
    }


    public function familyUserType($request, $auth)
    {
        return DB::transaction(function () use ($request, $auth) {
            // Lock the family row first so the admin cap below cannot be raced
            // by a second promotion landing between the count and the write.
            $family = Family::query()->lockForUpdate()->find($request->family_id);
            if (!$family) throw new \Exception(__('not found'));

            // Only the owner changes roles.
            if ((int) $family->user_id !== (int) $auth->id) throw new \Exception('not allowed');

            $familyUser = $this->familyUserRepository->getFamilyUser($request->user_id, $family->id);
            if (!$familyUser) throw new \Exception('not found');
            if ((int) $familyUser->user_type === 2 || (int) $family->user_id === (int) $request->user_id) {
                throw new \Exception('not allowed');
            }

            if ($request->type == 1 && $this->familyUserRepository->lockedAdminsNum($family->id) >= $family->num_admins) throw new \Exception('full admins');
            if ($request->type == 0 && $this->familyUserRepository->lockedMembersNum($family->id) >= $family->num) throw new \Exception('full members');

            $familyUser->user_type = $request->type;
            $familyUser->save();
            $user = $this->userRepository->findById($request->user_id);

            return [$family, $user];
        });
    }


    public function memberList($familyId)
    {
        $family =  $this->familyRepository->findById($familyId);

        if (!$family) throw new \Exception('not found');
        $owner = FamilyUserReads::owner($family->user_id);

        $adminIds = $this->familyUserRepository->adminIds($family->id);
        $memberIds = $this->familyUserRepository->memberIds($family->id);

        $admins = FamilyUserReads::admins($adminIds);

        $members = FamilyUserReads::members($memberIds, 20);
        return [$owner, $admins, $members];
    }

    public function exitMember(User $user)
    {
        // the owner's own row is the family: leaving would leave a family with no way in and no way to be deleted or replaced
        if ($this->familyRepository->findByUserId($user->id)) throw new \Exception(__('owner can not exit family'));
        $this->familyUserRepository->exitUser($user->id);
        $user->update(['family_id' => 0]);
    }
}
