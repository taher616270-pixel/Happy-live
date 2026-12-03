<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

/** One payment method of one charging agent: a free name (the agent's own text, not a translation) and a picture. */
class ChargeAgencyPaymentMethod extends Model
{
    protected $table = 'f_payment_gateways__charge_agency_payment_methods';

    protected $fillable = ['agency_id', 'name', 'image', 'sort'];

    protected $casts = ['sort' => 'integer', 'agency_id' => 'integer'];
}
