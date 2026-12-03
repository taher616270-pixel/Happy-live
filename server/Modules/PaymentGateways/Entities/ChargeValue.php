<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

class ChargeValue extends Model
{

    protected $table = 'charge_values';

    // usd became DECIMAL(30,14) in 2026_09_29_090000 (was DOUBLE) - PDO
    // always returns DECIMAL columns as strings, and without a cast that
    // surfaces raw (e.g. "10.00000000000000") to the admin panel and API.
    protected $casts = [
        'usd' => 'float',
    ];
}
