<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Illuminate\Support\Facades\DB;

/**
 * Whether a user is the BD of an agency, exactly: the agency's bd_id is an admin_users row of type bd whose app_id is this user (a BD is an app
 * user, owner 11-12). A BD reads the full page of his own agencies like their members and managers do (owner 11-20); another BD's agency is a
 * visitor's page for him. A suspended BD (owner 11-13) opens nothing of the BD, so he is a visitor here too.
 */
final class AgencyBdAccess
{
    public static function isBdOf(mixed $user, mixed $agencyId): bool
    {
        $userId = (int) ($user->id ?? 0);
        $agencyId = (int) $agencyId;
        if ($userId <= 0 || $agencyId <= 0) {
            return false;
        }

        $bdId = DB::table('agencies')->where('id', $agencyId)->whereNull('deleted_at')->value('bd_id');
        if ($bdId === null || (int) $bdId <= 0) {
            return false;
        }

        $row = DB::table('admin_users')->where('id', (int) $bdId)->where('type', 'bd')->whereNull('deleted_at')->first(['app_id', 'earnings_transfer_enabled']);

        return $row !== null && (string) $row->app_id === (string) $userId && (int) ($row->earnings_transfer_enabled ?? 0) !== 1;
    }
}
