<?php

namespace Modules\Mall\Repositories;

use Modules\Mall\Models\Pack;
use App\Domain\Repositories\AbstractRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;


/**
 * @property  Pack $model
 */
class PackRepository extends AbstractRepository
{


    public function __construct()
    {
        parent::__construct(new Pack());
    }


    public function userPack($userId, $wareId)
    {
        return $this->model->query()->where('user_id', $userId)->where('target_id', $wareId)->whereNull('vip_user_id')->first();   // a VIP's own row is never "the pack the user holds"
    }

    public function updateExpire($pack, $expire)
    {
        $pack->increment('expire', $expire);
        return true;
    }

    public function updatePrice($pack, $price)
    {
        $pack->increment('price', $price);
        return true;
    }

    public function updatePriceWithExpire($pack, $expire, $price)
    {
        $this->updateExpire($pack, $expire);
        $this->updatePrice($pack, $price);
        $this->updatePacks($pack);
        return true;
    }

    public function updatePacks($pack)
    {
        $pack->save();
        return true;
    }

    public function delete($pack)
    {
        $pack->delete();
        return true;
    }

    public function getExistingPack($userId, $type, $targetId)
    {
        return $this->model->where(['user_id' => $userId, 'type' => $type, 'target_id' => $targetId])->value('id');
    }

    public function getTargetIdsByUserAndType($userId, array $types)
    {
        return $this->model->where(['user_id' => $userId])->whereIn('type', $types)->pluck('target_id')->toArray();
    }

    public function deleteExpirePack()
    {
        // a frame that ended with the clock stops showing at once (the reads hide it); the identity push is told here, when the row goes
        $ended = $this->model->query()->where('expire', '!=', 0)->where('expire', '<=', Carbon::now()->timestamp);
        \Modules\Mall\Support\IdentityLook::around($ended, fn () => $ended->delete());
        return true;
    }


    //    public function packsJoinWithGift($userId, $type): \Illuminate\Support\Collection
    //    {
    //        return $this->model->join('gifts as b', 'packs.target_id', '=', 'b.id')
    //            ->where(['packs.user_id' => $userId, 'packs.type' => $type])
    //            ->selectRaw("packs.*,b.name,b.show_img,b.price")
    //            ->get();
    //    }

    //    public function packsJoinWithWare($userId, $type): \Illuminate\Support\Collection
    //    {
    //        return $this->model->join('wares as b', 'packs.target_id', '=', 'b.id')
    //            ->where(['packs.user_id' => $userId, 'packs.type' => $type])
    //            ->selectRaw("packs.*,b.name,b.show_img,b.title,b.color, b.img2 as img2")
    //            ->get();
    //    }

    public function packsJoinWithWare($userId, $type, array $additionalRelations = []): Collection|array
    {
        return $this->model
            ->with(array_merge(['ware:id,id,name,show_img,title,color,img2,image_type'], $additionalRelations))
            ->where('user_id', $userId)
            ->where('type', $type)
            ->notEnded()
            ->get();
    }

    public function getByUserId($userId, $packId)
    {
        return $this->model->where(['user_id' => $userId, 'id' => $packId])->first();
    }

    public function  bestSale()
    {
        return $this->model->select('target_id', \DB::raw('SUM(num) as total_num'))->groupBy('target_id')->with('ware')->orderByDesc('total_num')->limit(10)->get();
    }

    public function userPacks($type, $userId, $perPage, $page)
    {
        return $this->model->where('user_id', $userId)
            ->when(isset($type), function ($query) use ($type) {
                $query->where('type', $type);
            })->active()->paginate($perPage, ['*'], 'page', $page);
    }

    public function pack($id, $userId)
    {
        return $this->model->query()->where('id', $id)->where('user_id', $userId)->where('is_used', 0)->where(function ($q) {
            $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
        })->first();
    }

    public function UnusedPack($id, $userId)
    {
        return $this->model->query()->where('id', $id)->where('user_id', $userId)->sendable()->first();
    }
}
