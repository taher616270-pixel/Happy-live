<?php

namespace Modules\Live\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/** The panel's picker that chooses a user who has no live stream yet (api/search/users8). Moved as it was from the base UserController and UserSearchRepository. */
class StreamOwnerPickersController extends Controller
{
    private const PER_PAGE = 10;

    public function usersLiveRoom(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = User::selectRaw('concat(name, " - ", '.\App\Support\Identity\UserNumber::column().') as name, id')->whereDoesntHave('ownerLiveStream')
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key));
            })
            ->orderBy('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return response()->json($users);
    }
}
