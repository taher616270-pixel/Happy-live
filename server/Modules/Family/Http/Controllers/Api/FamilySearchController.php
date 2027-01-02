<?php

namespace Modules\Family\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\IdSearch;
use Illuminate\Http\Request;

/**
 * GET api/search/users4: the admin family form's picker of users who are in no family yet. It lived in the base user search
 * (UserController::userFamily -> UserService -> UserRepository -> UserSearchRepository); the families own it now.
 */
class FamilySearchController extends Controller
{
    public function usersWithoutFamily(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $perPage = 10;

        $users = User::select('id', 'name', 'uid') // keep light select
            ->where(function ($query) {
                $query->where('family_id', 0)
                    ->orWhereNull('family_id');
            })
            ->where(function ($query) use ($key) {
                $query->fitterByUid($key)
                    ->orWhere('name', 'like', IdSearch::containsText($key))
                    ->orWhere('id', 'like', IdSearch::contains($key));
            })
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(fn ($user) => [
                'id' => $user->id,
                'name' => $user->uid . ' - ' . $user->name, // accessor used here
            ]);

        return response()->json($users);
    }
}
