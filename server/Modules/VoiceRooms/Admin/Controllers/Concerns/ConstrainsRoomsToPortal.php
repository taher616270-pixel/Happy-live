<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use App\Support\FeatureCalls;

/**
 * The two scope hooks the rooms screens of the country and region portals need (the host controller may override either one: the platform
 * admin's own screens do). The territories belong to the administrative positions feature, so it answers them through the
 * regions.constrain_rooms and regions.constrain_room_grid feature calls; without it there is no territory to narrow by and the
 * query is left as it is.
 */
trait ConstrainsRoomsToPortal
{
    /** Which owners' rooms a single /rooms/{id} lookup may resolve. */
    protected function constrainRoomsToPortal($query)
    {
        return FeatureCalls::call('regions.constrain_rooms', $query, $query);
    }

    /** The same restriction applied to the grid's model: rooms whose owner lives in a country in scope. */
    protected function constrainGridToPortalCountries($query): void
    {
        FeatureCalls::call('regions.constrain_room_grid', null, $query);
    }
}
