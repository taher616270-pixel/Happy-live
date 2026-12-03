<?php

namespace Modules\VoiceRooms\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\VoiceRooms\Services\RoomOwnerSearch;

/** The panel's pickers that choose the owner of a voice room (api/search/users7). Moved as it was from the base UserController. */
class RoomOwnerPickersController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly RoomOwnerSearch $search) {}

    public function usersAudioRoom(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->search->searchAudioOwnerWithPage($key, $page, self::PER_PAGE);

        return response()->json($users);
    }
}
