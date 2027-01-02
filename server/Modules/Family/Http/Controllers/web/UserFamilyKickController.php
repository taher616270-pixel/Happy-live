<?php

namespace Modules\Family\Http\Controllers\web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;

/**
 * "Kick this user out of his family" from his profile (POST /admin/users/{id}/kick-family, route name
 * users.kick-family): the users screen's own grant ('kick-family-switch-users') or the platform administrator.
 */
class UserFamilyKickController extends Controller
{
    public function kickFamily($id)
    {
        if (! Admin::user()->can('kick-family-switch-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $user = User::findOrFail($id);

        if (Family::query()->where('user_id', $user->id)->exists()) {
            return response()->json(['status' => false, 'message' => __('This User is the host Of family can\'t delete it go to remove family first')], 422);
        }

        $user->family_id = null;
        FamilyUser::where('user_id', $user->id)->delete();
        $user->save();

        return response()->json(['status' => true, 'message' => __('family::dashboard.successful')]);
    }
}
