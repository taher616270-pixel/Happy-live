<?php

namespace Modules\Gifts\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Http\Resources\GiftLogResource;

class GiftLogController extends Controller
{
    public function giftLogsList(Request $request)
    {
        $userId = $request->user()->id;
        if ($request->user_id) {
            $user = User::where('id', $request->user_id)->exists();
            if (!$user)
                return Common::apiResponse(0, 'not found', null, 404);
            $userId = $request->user_id;
        }
        $giftTotal = GiftLog::where(function ($q) use ($userId) {
            $q->where('receiver_id', $userId)
                ->orWhere('sender_id', $userId);
        })
            ->selectRaw('receiver_id, sender_id, SUM(giftPrice) as totalPrice')
            ->groupBy('receiver_id', 'sender_id')
            ->get();

        $gl = GiftLog::select('giftId', DB::raw('SUM(giftPrice) as t'))
            ->where('sender_id', $userId)
            ->with('receiver:id,sub_receiver_level,sub_sender_level')
            ->whereHas('gift')
            ->where('giftId', '!=', 0)
            ->groupBy('giftId')
            ->orderByDesc('t')
            ->with('gift.category')
            ->get();

        GiftLogResource::setGiftTotal($giftTotal);

        return Common::apiResponse(1, 'ok', GiftLogResource::collection($gl));
    }
}
