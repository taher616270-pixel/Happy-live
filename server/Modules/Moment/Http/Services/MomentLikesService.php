<?php

namespace Modules\Moment\Http\Services;

use App\Models\User;
use Modules\Moment\Entities\Moment;

class MomentLikesService extends MomentBaseModelService
{

    public function __construct(Moment $model) { parent::__construct($model); }

    public function likeOrUnLike( Moment $moment, User $user)
    {
        $userId = $user->id;
        $likeData  = $moment->likes()->where('user_id', $userId)->first();
        if ($likeData){
            $likeData->delete();
            return 'un Like';
        }else{
            $moment->likes()->create([
                                       'user_id' => $userId,
                                   ]);
             return 'Like';
        }
        return true;
    }

    /**
     * @param $moment
     * @return mixed
     */
    public function showLikes($moment)
    {
        return $moment->likes()->with([

            'user' => function ($query) {
                $query->withoutProfileAppends()->with('profile')->select(['id', 'name', 'uid']);
            }
        ])->orderByDesc('id')->paginate(10);
    }

}
