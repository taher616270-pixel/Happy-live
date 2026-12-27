<?php

namespace Modules\AgencyApp\Traits;

use Modules\AgencyApp\Entities\AgencyFreezeHistory;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * voice-room/meow-live-backend#442: the agencies grids asked for each row's last freeze/unfreeze
 * (and the admin who did it) with two queries per row. As a relation it is two queries per PAGE.
 */
trait HasLastFreezeChange
{
    public function lastFreezeChange(): HasOne
    {
        return $this->hasOne(AgencyFreezeHistory::class, 'agency_id')->latestOfMany('id');
    }
}
