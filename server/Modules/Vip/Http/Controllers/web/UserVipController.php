<?php

namespace Modules\Vip\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * The panel's "remove this VIP grant" route (POST /admin/delete-user-vip/{id}), moved from UserController by A8: the users screen's own
 * grant ('edit-users') or the platform administrator, then the grant, ALL of its packs and the user's current-vip pointer, in one
 * transaction; an id that is not there (a second click, a second admin) is a 404. (The grid row action DeleteUserVipAction removes only
 * the packs with get_type = 1: the two differ and stay as they were until the owner decides.)
 */
class UserVipController extends Controller
{
    public function deleteUserVip($id)
    {
        if (! Admin::user()->can('edit-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $userVip = UserVip::find($id);
        if (! $userVip) {
            abort(404);
        }

        DB::transaction(fn () => VipCommon::removeUserVip($userVip));

        return Redirect::back();
    }
}
