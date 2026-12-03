<?php

namespace Modules\PaymentGateways\Entities\Concerns;

use App\Support\FeatureModels;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** the application form of a shipping agency: a row of the agencies feature, found by its key (empty without that feature) */
trait AgencyAdditionalInfoTraits
{
    public function additionalInfo(): HasOne
    {
        return $this->hasOne(FeatureModels::of('agency_additional_info'), 'agency_id');
    }
}
