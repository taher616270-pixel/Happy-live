<?php

namespace Modules\PaymentGateways\Entities;

use Modules\PaymentGateways\Entities\PaymentWithdrawField;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentWithdrawType extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function withdrawFields()
    {
        return $this->hasMany(PaymentWithdrawField::class, 'payment_withdraw_type_id');
    }
}
