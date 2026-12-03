<?php

namespace Modules\Wallet\Entities;




use App\Models\User;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Illuminate\Database\Eloquent\Model;

class CoinLog extends Model
{

    protected $table = 'coin_logs';

    protected $guarded = [];

    // paid_usd became DECIMAL(30,14) in 2026_09_29_090000 (was DOUBLE) -
    // PDO always returns DECIMAL columns as strings, and without a cast
    // that surfaces raw (e.g. "10.00000000000000") to the admin panel and API.
    protected $casts = [
        'paid_usd' => 'float',
    ];


    /**
     * The price of the purchase is written on the row when the order is made (rate_n = coins per 1 USD then): the delivery that comes later
     * (status 0 -> 1) keeps it, and a report of an old month reads what was true then. Only where the payment gateways' column exists and the
     * rate is known; fee_percent (the gateway commission) is written by the quote of the package (L3), not guessed here.
     */
    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            if ($log->getAttribute('rate_n') !== null || ! \App\Support\SchemaProbe::hasColumn('coin_logs', 'rate_n')) {
                return;
            }
            $rate = (float) (\App\Helpers\Common::getConfig('one_usd_value_in_coins') ?: 0);
            if ($rate > 0) {
                $log->setAttribute('rate_n', $rate);
            }
        });
    }

    public function owner()
    {
        return $this->morphTo(__FUNCTION__, 'user_type', 'user_id')
            ->withDefault(function ($model, $relation) {
                return new \App\Models\User();
            });
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }



    public function shippingAgency()
    {
        return $this->belongsTo(ShippingAgency::class, 'user_id');
    }
}
