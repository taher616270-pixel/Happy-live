<?php

namespace Modules\PaymentGateways\Entities;

use Modules\PaymentGateways\Entities\PaymentWithdrawType;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPaymentWithdraw extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function payment_withdraw_type()
    {
        return $this->belongsTo(PaymentWithdrawType::class);
    }
}
