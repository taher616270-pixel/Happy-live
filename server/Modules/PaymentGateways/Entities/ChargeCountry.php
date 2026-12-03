<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

class ChargeCountry extends Model
{
    protected $guarded = [];

    public function country()
    {
        return $this->belongsTo(\App\Support\FeatureModels::of('country'));
    }
}
