<?php

namespace Modules\Live\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use Modules\Live\Admin\Controllers\Concerns\LiveStreamsPortalTrait;

/** The live-rooms screen of the platform admin: every stream, narrowed only by the country picked in the panel's filter. */
class LiveStreamController extends MainController
{
    use LiveStreamsPortalTrait;

    // PermissionTypeSeeder also seeds a dedicated 'live-rooms' permission
    // group, and the country portal checks against it instead of this one -
    // looked like drift at first read. LiveStreamPortalGridRendersWithRowsTest
    // hard-codes both as current, intended state (region/admin managers hold
    // browse-/show-rooms; country managers hold browse-/show-live-rooms), so
    // this is left as-is: unifying the two is an RBAC rollout decision
    // (granting live-rooms to existing region/admin roles), not a bug fix.
    public $permission_name = 'rooms';

    protected function roomsScreenIsAdmin(): bool
    {
        return true;
    }

    protected function streamsUrl(): string
    {
        return url('admin/live-rooms');
    }

    protected function userUrl(int $id): ?string
    {
        return admin_url('users/' . $id);
    }

    /** The platform admin sees every stream (narrowed only by the country picked in the panel's filter). */
    protected function constrainRoomsToPortal($query)
    {
        return $query;
    }

    protected function constrainGridToPortalCountries($query): void
    {
        $countryIds = Common::filteredAreaIds();

        if ($countryIds) {
            $query->whereHas('owner.country', function ($q) use ($countryIds) {
                $q->whereIn('id', $countryIds);
            });
        }
    }

    /** No tenancy to check: a batch delete such as 3,4,5 goes straight to the form. */
    protected function authorizeRoomForPortal($id): void
    {
    }
}
