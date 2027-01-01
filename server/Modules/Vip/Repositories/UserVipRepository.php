<?php

namespace Modules\Vip\Repositories;

use Modules\Vip\Entities\UserVip;
use App\Domain\Repositories\AbstractRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;


/**
 *@property UserVip $model
 */
class UserVipRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new UserVip());
    }

    public function findByUserId($userId)
    {
        return $this->model->where('user_id', $userId)->orderBy('expire', 'DESC')->first();
    }

    public function getAllByUserId($userId)
    {
        return $this->model->where('user_id', $userId)->with('OVip')->where(function ($query) {

            $query->where('expire', '>', Carbon::now()->timestamp)->orWhereNull('expire')->orWhere('expire', 0);
        })->orderBy('id')->get();
    }

    public function deleteExpireUserVip()
    {
        $ended = $this->model->query()->where('expire', '!=', 0)->where('expire', '<', Carbon::now()->timestamp);
        $users = (clone $ended)->distinct()->pluck('user_id');
        $ended->delete();
        foreach ($users as $userId) {
            \App\Support\IdentityAttributes::changed((int) $userId);
        }
        return true;
    }

    public function findById($id)
    {
        return $this->model->find($id);
    }

    public function getByUserId($userId,array $additionalRelations = []): Collection
    {
        $userQuery = $this->model->where("user_id", $userId);
        $userQuery = $additionalRelations ? $userQuery->with($additionalRelations) : $userQuery;
        return $userQuery->get();
    }

    /**
     * #284 HIGH: scoped to the caller - this row backs /vips/use (activate OR
     * deactivate). Unscoped, any authenticated user could pass another user's
     * vip_id and deactivate their active VIP (VipCommon::deactivateVip() takes
     * no ownership parameter of its own; the row it is handed is the only
     * gate). $userId is required, not optional, so a future caller cannot
     * silently regain the unscoped read by omitting it.
     */
    public function findByIdWithOVip($id, $userId)
    {
        return $this->model->with("OVip")->has("OVip")->where('user_id', $userId)->find($id);
    }

}
