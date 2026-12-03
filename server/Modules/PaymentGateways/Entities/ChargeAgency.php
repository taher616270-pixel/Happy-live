<?php

namespace Modules\PaymentGateways\Entities;

use Modules\PaymentGateways\Entities\ShippingAgency as ModelsAgency;
use Illuminate\Database\Eloquent\Model;

class ChargeAgency extends Model
{
    protected $guarded = [];

    public function agency()
    {
        return $this->belongsTo(ModelsAgency::class);
    }
}
