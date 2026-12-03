<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

/** A charging agency's request to take coins out: the coins are held in agencies.pending_coins until the admin decides. */
class AgencyWithdrawRequest extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'f_payment_gateways__agency_withdraw_requests';

    protected $guarded = [];

    protected $casts = ['coins' => 'integer', 'agency_id' => 'integer', 'requester_id' => 'integer', 'fields' => 'array', 'decided_at' => 'datetime'];
}
