<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Resources\Api\V1\UserResourceSearchV2;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Services\UserCounterServices;
use App\Repositories\Community\SearchRepositoryInterface;

class CommunityController extends Controller
{

    protected $searchRepository;

    public function __construct(SearchRepositoryInterface $searchRepository)
    {
        $this->searchRepository = $searchRepository;
    }

    // search
    public function mergeSearchV2(Request $request): JsonResponse
    {
        $keywords = $request->keywords;
        $user = Auth::user();
        $user_id = $user->id;

        if (!$keywords || !$user_id) {
            return Common::apiResponse(0, __('Missing parameters'));
        }

        $this->searchRepository->saveSearchHistory($user_id, $keywords);

        // each feature that hides people from a search (its own block list) says so through the search.filter slot
        $blockedUserIds = \App\Support\SearchFilters::excludedUserIds((int) $user_id);

        $result = ['user' => UserResourceSearchV2::collection($this->searchRepository->userSearchHandV2($user_id, $keywords, $blockedUserIds)), ] + \App\Support\UserPayload::extras(null, 'search_sources', $user, ['keywords' => $keywords, 'user_id' => $user_id, 'version' => 2, 'blocked' => $blockedUserIds]);

        return Common::apiResponse(1, '', $result, paginationKey: 'user');
    }

    // official message
    public function notifications(Request $request): JsonResponse
    {
        // 0 => 'entity', 1 => 'sys',
        $data = $request->validate([
            'type' => 'required|integer|in:0,1',
        ]);

        $userId = $request->user()->id;
        if (!$userId) return Common::apiResponse(0, 'un_auth');

        $data = $this->searchRepository->getNotifications($userId,$data['type']);

        // reading the list marks nothing: the user's read state moves with POST community/notifications/read_all (or one id's read/open)
        return Common::apiResponse(1, '', $data);
    }
}
