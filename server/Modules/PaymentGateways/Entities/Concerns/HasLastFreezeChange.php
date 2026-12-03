<?php

namespace Modules\PaymentGateways\Entities\Concerns;

use App\Support\FeatureModels;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * meow-live-backend#442: the agencies grids asked for each row's last freeze/unfreeze
 * (and the admin who did it) with two queries per row. As a relation it is two queries per PAGE.
 * The history is a row of the agencies feature, found by its key (empty without that feature).
 */
trait HasLastFreezeChange
{
    public function lastFreezeChange(): HasOne
    {
        return $this->hasOne(FeatureModels::of('agency_freeze_history'), 'agency_id')->latestOfMany('id');
    }
}
