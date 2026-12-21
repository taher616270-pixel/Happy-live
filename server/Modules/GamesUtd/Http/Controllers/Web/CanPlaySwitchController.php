<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Encore\Admin\Facades\Admin;

/**
 * The "can play" switch of the user profile (POST admin/users/{id}/toggle-can-play, permission
 * can-Play-switch-users).
 */
class CanPlaySwitchController extends Controller
{
    public function __invoke($id)
    {
        if (! Admin::user()->can('can-Play-switch-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $user = User::findOrFail($id);
        $user->can_play = $user->can_play == 2 ? 3 : 2;
        $user->save();

        if ($user->online) {
            $can_play = $user->can_play ?? 0;
            $show_invite_code = $user->show_invite_code ?? 0;
            broadcast(new \App\Events\UserStatus(['show_invite_code' => $show_invite_code == 1, 'game_available' => $can_play == 2], $user->id));
        }

        $msg = $user->can_play == 2
            ? __('Can play has been enabled!')
            : __('Can play has been disabled!');

        return response()->json(['status' => true, 'message' => $msg]);
    }
}
