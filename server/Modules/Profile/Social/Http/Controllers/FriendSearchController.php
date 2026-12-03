<?php

namespace Modules\Profile\Social\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResourceSerche;
use Illuminate\Support\Facades\Auth;
use Modules\Profile\Social\Services\FriendSearch;

/** GET search/user-friends: my friends, searched by name or number. */
class FriendSearchController extends Controller
{
    public function __construct(private readonly FriendSearch $friends)
    {
    }

    public function index()
    {
        $userId = (int) Auth::id();
        $currentPage = request()->has('page') ? request()->page : 1;

        $users = $this->friends->forUser($userId, request()->keywords, 10, (int) $currentPage);

        return Common::apiResponse(1, 'success', ['user' => UserResourceSerche::collection($users), 'number_of_friends' => $users->total()]);
    }
}
