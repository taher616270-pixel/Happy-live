<?php

namespace Modules\Invitation\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Encore\Admin\Facades\Admin;

/**
 * The user profile's "show invite code" switch (POST admin/users/{id}/toggle-invite-code, gate invite-switch-users): it was a method of
 * the base users screen until 2026-10-23. Same uri, name, gate and answer.
 */
class InviteCodeSwitchController extends Controller
{
    public function __invoke($id)
    {
        if (! Admin::user()->can('invite-switch-users') && ! Admin::user()->can('*')) {
            abort(403);
        }

        $user = User::findOrFail($id);
        $userSetting = $user->userSetting;

        if (!$userSetting) {
            return response()->json(['status' => false, 'message' => __('User setting not found')], 404);
        }

        $userSetting->show_invite_code = !$userSetting->show_invite_code;
        $userSetting->save();

        $msg = $userSetting->show_invite_code
            ? __('Show invite code has been enabled!')
            : __('Show invite code has been disabled!');

        return response()->json(['status' => true, 'message' => $msg]);
    }
}
