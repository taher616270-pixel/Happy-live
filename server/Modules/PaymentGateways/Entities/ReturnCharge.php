<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturnCharge extends Model
{
    use HasFactory;
    protected $guarded = [];

    // coins/charger_amount/receiver_amount became DECIMAL(18,2) in
    // 2026_09_28_100100, and usd became DECIMAL(30,14) in
    // 2026_09_29_090000 (all were DOUBLE) - PDO always returns DECIMAL
    // columns as strings, and without a cast that surfaces raw
    // (e.g. "10.00000000000000") to the admin panel and API.
    protected $casts = [
        'coins' => 'float',
        'charger_amount' => 'float',
        'receiver_amount' => 'float',
        'usd' => 'float',
    ];
}
