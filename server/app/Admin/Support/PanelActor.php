<?php

namespace App\Admin\Support;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;

/**
 * The signed-in panel user, as OUR model.
 *
 * WHY THIS IS NOT JUST Admin::user(). laravel-admin's facade hands back
 * whatever object is in the guard, and the class of that object is decided by
 * whoever logged it in - not by config. A browser login goes through the
 * 'admin' provider and yields App\Models\Admin, so anything our model adds
 * (isPlatformAdmin, the RBAC helpers in App\Traits\AdminTraits\HasPermissions)
 * is there. An in-process caller can log in something else:
 * App\Console\Commands\SmokeAdminPages resolves its super admin as
 * Encore\Admin\Auth\Database\Administrator - config('admin.database.users_model')
 * - and calls Admin::guard()->login($it). Under that session every call to a
 * method only our model has is a BadMethodCallException, i.e. a 500. `appgo:smoke-admin` probes every page and the one page
 * that asked the user object a question of its own was the one page that died.
 *
 * IDENTITY IS THE ROW, NOT THE CLASS. Both classes are the same admin_users
 * row, so when the guard holds something else this re-reads our model by the
 * authenticated id rather than refusing a legitimate operator. What it does not
 * do is guess: an object with no usable id, an id with no row, or no session at
 * all answers null, and every caller treats null as "not allowed".
 *
 * FAIL CLOSED, ALWAYS. isPlatformAdmin() here returns false for every case it
 * cannot answer positively - no user, foreign class with no id, deleted row.
 * A 403 is the only wrong-but-safe outcome; a 500 tells an operator the panel
 * is broken, and an accidental true would hand the install's payout settings to
 * whoever asked.
 */
final class PanelActor
{
    /** The signed-in panel user as App\Models\Admin, or null when there is no answering it. */
    public static function current(): ?Admin
    {
        $actor = AdminFacade::user();

        if ($actor instanceof Admin) {
            return $actor;
        }

        $id = is_object($actor) && method_exists($actor, 'getAuthIdentifier')
            ? $actor->getAuthIdentifier()
            : null;

        return is_int($id) || (is_string($id) && $id !== '') ? Admin::find($id) : null;
    }

    /** Whether the signed-in panel user is a platform administrator. False whenever that cannot be established. */
    public static function isPlatformAdmin(): bool
    {
        return (bool) self::current()?->isPlatformAdmin();
    }
}
