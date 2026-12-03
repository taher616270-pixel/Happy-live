<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

class UserCoinPayment extends Model
{
    protected $table = 'user_coin_payments';

    protected $guarded = [];

    public function coin(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Coin::class, 'coin_id');
    }
}
