<?php

namespace Modules\Family\Repositories;

use App\Domain\Repositories\AbstractRepository;
use App\Models\User;
use App\Support\KnownRelations;
use Illuminate\Database\Eloquent\Model;
use Modules\Family\Entities\FamilyUser;

class FamilyUserRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new FamilyUser());
    }

    /**
     * The seat counts below read WITH a lock (FOR UPDATE reads what is committed now, not the transaction's snapshot), for a caller that
     * already holds the family row: a plain COUNT inside a transaction opened earlier by the request would answer with the old number.
     */
    public function lockedMembersNum($familyId): int
    {
        return (int) $this->model->query()->where('family_id', $familyId)->where('status', 1)->lockForUpdate()->count();
    }

    public function lockedAdminsNum($familyId): int
    {
        return (int) $this->model->query()->where('family_id', $familyId)->where('status', 1)->where('user_type', 1)->lockForUpdate()->count();
    }

    public function lockedAcceptedRowsOf($userId): int
    {
        return (int) $this->model->query()->where('user_id', $userId)->where('status', 1)->lockForUpdate()->count();
    }

    /** checkIsAdmin read with a lock: inside a transaction opened earlier a plain read still answers from the old snapshot and misses an admin removed since. */
    public function checkIsAdminLocked($familyId, $userId): bool
    {
        return $this->model->query()->where('user_type', 1)
            ->where('user_id', $userId)
            ->where('family_id', $familyId)
            ->where('status', 1)->lockForUpdate()->value('id') !== null;
    }

    public function checkIsAdmin($familyId, $userId)
    {
        return $this->model->query()->where('user_type', 1)
            ->where('user_id', $userId)
            ->where('family_id', $familyId)
            ->where('status', 1)->exists();
    }

    /** 0 member, 1 admin, 2 owner of an accepted (status 1) row of this family; null when the user is not an accepted member of it. */
    public function roleOf($familyId, $userId): ?int
    {
        $type = $this->model->query()
            ->where('family_id', $familyId)->where('user_id', $userId)->where('status', 1)
            ->value('user_type');

        return $type === null ? null : (int) $type;
    }

    public function admin($userId)
    {
        return $this->model->query()->where('user_type', 1)
            ->where('user_id', $userId)->where('status', 1)->first();
    }

    public function checkSendJoinRequest($userId, $familyId)
    {
        return $this->model->where('user_id', $userId)->where('family_id', $familyId)->where('status', 0)->exists();
    }

    public function checkFamilyMember($userId, $familyId)
    {
        return $this->model->where('user_id', $userId)->where('family_id', $familyId)->where('status', 1)->exists();
    }

    public function delete($familyId)
    {
        $this->model->where('family_id', $familyId)->delete();
        return true;
    }
    public function deleteUserFromFamily($userId, $familyId)
    {
        $this->model->where('family_id', $familyId)->where('user_id', $userId)->delete();
        return true;
    }

    public function requestUsersList($userId, $familyId)
    {
        return $this->model->query()
            ->with(['user' => fn($q) => $q->with(KnownRelations::of(User::class, [
                'profile' => fn ($p) => $p->select('id', 'user_id', 'avatar', 'birthday'),
                'country' => fn ($c) => $c->select('id', 'name', 'flag'),
            ]))])
            ->where('family_id', $familyId)
            ->where('user_id', '!=', $userId)->where('status', 0)->get();
    }

    public function findById($id)
    {
        return $this->model->find($id);
    }

    public function findByUserId($userId)
    {
        return $this->model->query()->where('user_id', $userId)->where('status', 1)->first();
    }

    public function deleteOldRequest($userId, $acceptRequestId)
    {
        $this->model->where('user_id', $userId)->where('status', 0)->where('id', '!=', $acceptRequestId)->delete();
        return true;
    }

    public function deleteRefusedRequest($refusedRequestId)
    {
        $this->model->where('id', $refusedRequestId)->delete();
        return true;
    }

    public function getFamilyUser($userId, $familyId)
    {
        return $this->model->where('user_id', $userId)->where('family_id', $familyId)->where('status', 1)->first();
    }

    public function adminIds($familyId)
    {
        return $this->model->where('family_id', $familyId)->where('status', 1)->where('user_type', 1)->pluck('user_id');
    }

    /** @return int[] the accepted members of the family, [$butUserId] left out */
    public function acceptedUserIdsBut($familyId, int $butUserId): array
    {
        return $this->model->where('family_id', $familyId)->where('status', 1)->where('user_id', '!=', $butUserId)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function memberIds($familyId)
    {
        return $this->model->where('family_id', $familyId)->where('status', 1)->where('user_type', 0)->pluck('user_id');
    }


    public function isMemberOfAny($userId): bool
    {
        return $this->model->query()->where('user_id', $userId)->where('status', 1)->exists();
    }

    public function exitUser($userId)
    {
        $this->model->query()->where('user_id', $userId)->delete();
    }
}
