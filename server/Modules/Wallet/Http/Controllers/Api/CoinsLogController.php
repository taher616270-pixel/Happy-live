<?php

namespace Modules\Wallet\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Http\Request;
use Modules\Wallet\Http\Resources\UserCoinLogResource;

class CoinsLogController extends Controller
{
    /** The signed-in user's own coin ledger, newest first, 15 a page; only `search_key` narrows it. */
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $searchKey = $request->search_key ?? null;

        $logs = UserCoinLog::where('user_id', $userId)
            ->when($searchKey, function ($query) use ($searchKey) {
                $query->where(function ($q) use ($searchKey) {
                    $q->where('type', 'like', "%{$searchKey}%")
                        ->orWhere('item_name', 'like', "%{$searchKey}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(15);

        return Common::apiResponse(1, '', UserCoinLogResource::collection($logs), 200);
    }
}
