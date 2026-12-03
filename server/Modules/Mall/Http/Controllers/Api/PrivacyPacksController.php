<?php

namespace Modules\Mall\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Mall\Models\Pack;
use App\Models\User;

/**
 * The public GET image-intro/{id}: the entrance intros a user holds (a store item). The privacy-pack switches (hide / un_hide /
 * getUserHides) are the privileges feature's, not this one's.
 */
class PrivacyPacksController extends Controller
{
    public function imageIntro($id)
    {
        if (!$id) return Common::apiResponse(false, 'messing user id parameter', null, 400);
        $user = User::find($id);
        if (! $user) return Common::apiResponse(false, 'user not found', null, 400);
        $dr = '';
        $pack = $this->heldPacks($user->id, 6);
        $pack = $pack->pluck('target_id');

        $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->findManyOfType($pack, 6);
        if (! $ware) return Common::apiResponse(false, ' not found', null, 400);
        if (!$ware->isEmpty()) {
            $dr = $ware->map(function ($w) {
                return [
                    'image' => $w->show_img,
                    'id' => $w->id,
                    // @deprecated always 0: the use counter (pack_logs) was never written by anything and is gone; the field stays because the app reads it
                    'count' => 0,
                ];
            });
        }

        if ($dr == '') {
            return Common::apiResponse(true, 'Success', []);
        }
        return Common::apiResponse(true, 'Success', $dr);
    }

    private function heldPacks($userId, $type)
    {
        return Pack::query()->with('ware')
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where(function ($q) {
                $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
            });
    }
}
