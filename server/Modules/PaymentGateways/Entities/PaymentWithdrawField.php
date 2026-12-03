<?php

namespace Modules\PaymentGateways\Entities;

use Modules\PaymentGateways\Entities\PaymentWithdrawType;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentWithdrawField extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function withdrawType()
    {
        return $this->belongsTo(PaymentWithdrawType::class, 'payment_withdraw_type_id');
    }
}
