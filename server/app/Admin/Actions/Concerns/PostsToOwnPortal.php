<?php

namespace App\Admin\Actions\Concerns;

use Illuminate\Support\Facades\Route;

/**
 * For an action drawn on more than one panel. The vendor posts every action to
 * admin_url('_handle_action_'), i.e. /admin/..., whichever panel drew it; a
 * tenant session reaching /admin is logged out by AuthenticateWeb
 * before the action runs. A portal that registers its own handle-action route
 * gets the button posted there instead; every other panel keeps the vendor
 * default.
 */
trait PostsToOwnPortal
{
    public function getHandleRoute()
    {
        $segment = (string) request()->segment(1);

        if ($segment !== trim((string) config('admin.route.prefix'), '/')
            && Route::has($segment . '.handle-action')) {
            return url($segment . '/_handle_action_');
        }

        return admin_url('_handle_action_');
    }
}
