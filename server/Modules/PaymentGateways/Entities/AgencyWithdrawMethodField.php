<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

/** A field the agent fills for one withdraw method (account number, holder name…). */
class AgencyWithdrawMethodField extends Model
{
    protected $table = 'f_payment_gateways__agency_withdraw_method_fields';

    protected $guarded = [];

    protected $casts = ['required' => 'boolean', 'sort' => 'integer'];
}
