<?php

namespace App\Services;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use stdClass;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 *
 * Deliberately a grab-bag, not a real domain: these are the small, mostly
 * unrelated leftovers (old center images, event avatars, a dead
 * admin-provisioning helper, hot-space stamping, admin role auth id) that didn't fit any of
 * the other domains. A future pass may split this further; for now
 * it exists so Common stops growing while these wait their turn.
 *
 * Common::switch_events/totalTime/createUserAdmin/IsFollow/
 * getRoleAuthId/setHourHot are now one-line delegators to this class.
 */
class MiscHelperService
{
    public  static function totalTime($TotalHours)
    {
        $hoursInt = (int) $TotalHours;
        $hours   = $TotalHours;
        $minutes = ceil(((float)$TotalHours - $hoursInt) * 60);
        return sprintf('%02d:%02d:00', $hours, $minutes);
    }

    /**
     * The admin_id a role belongs to for the given admin. A scoped-portal account and its
     * sub account both roll up to the root account's own id — a sub account edits
     * the roles its parent owns, never its own separate set.
     */
    public static function getRoleAuthId($userId)
    {
        $userId = $userId ?? auth()->id();
        $user = DB::table('admin_users')->where('id', $userId)->first();
        if (! $user) {
            return null;
        }
        if (in_array($user->type, \App\Http\Middleware\AuthenticateWeb::tenantSubTypes(), true)) {
            return $user->parent_id;
        }
        return $user->id;
    }
}
